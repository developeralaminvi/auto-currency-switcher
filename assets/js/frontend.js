/**
 * Auto Currency Switcher Frontend JS - Clean Hostinger & Cache-Bypass Handler
 */
(function($){
    'use strict';

    function getCookie(name) {
        var match = document.cookie.match(new RegExp('(^| )' + name + '=([^;]+)'));
        if (match) return decodeURIComponent(match[2]);
        return null;
    }

    function setCookie(name, value, days) {
        var expires = "";
        if (days) {
            var date = new Date();
            date.setTime(date.getTime() + (days*24*60*60*1000));
            expires = "; expires=" + date.toUTCString();
        }
        document.cookie = name + "=" + encodeURIComponent(value) + expires + "; path=/";
    }

    function reloadWithCurrency(currency) {
        try {
            var url = new URL(window.location.href);
            url.searchParams.set('currency', currency);
            url.searchParams.set('_t', Date.now());
            window.location.href = url.toString();
        } catch(e) {
            window.location.reload();
        }
    }

    function setCurrency(currency) {
        // Save cookie & localStorage
        setCookie('acsw_currency', currency, 365);
        localStorage.setItem('acsw_currency', currency);

        // Update UI button code
        $('#acsw-float-btn .acsw-btn-code').text(currency);
        if (typeof acsw_params !== 'undefined' && acsw_params.flag_urls && acsw_params.flag_urls[currency]) {
            $('#acsw-float-btn .acsw-btn-flag img').attr('src', acsw_params.flag_urls[currency]);
        }

        // Send AJAX to update PHP session, then reload with ?currency=XXX to bypass host cache
        if (typeof acsw_params !== 'undefined') {
            $.post(acsw_params.ajax_url, {
                action: 'acsw_set_currency',
                currency: currency
            }, function() {
                reloadWithCurrency(currency);
            }).fail(function(){
                reloadWithCurrency(currency);
            });
        } else {
            reloadWithCurrency(currency);
        }
    }

    $(document).ready(function(){
        var $btn = $('#acsw-float-btn');
        var $popup = $('#acsw-popup');
        var $overlay = $('#acsw-overlay');
        var $close = $('#acsw-close-btn');

        function openPopup() {
            $popup.addClass('acsw-open');
            $overlay.addClass('acsw-open');
            $btn.addClass('acsw-open');
            $('body').css('overflow','hidden');
        }

        function closePopup() {
            $popup.removeClass('acsw-open');
            $overlay.removeClass('acsw-open');
            $btn.removeClass('acsw-open');
            $('body').css('overflow','');
        }

        $btn.on('click', function(e){
            e.stopPropagation();
            if ($popup.hasClass('acsw-open')) {
                closePopup();
            } else {
                openPopup();
            }
        });

        $close.add($overlay).on('click', function(){
            closePopup();
        });

        $('.acsw-currency-item').on('click', function(){
            var cur = $(this).data('currency');
            if (!cur) return;
            $('.acsw-currency-item').removeClass('active');
            $(this).addClass('active');
            setCurrency(cur);
        });

        // Auto geolocation via JS fallback if no cookie and geo enabled
        if (typeof acsw_params !== 'undefined') {
            var currentCookie = getCookie('acsw_currency');
            var localCurrency = localStorage.getItem('acsw_currency');
            
            if (!currentCookie && !localCurrency && acsw_params.enable_geo === 'yes') {
                fetch('https://ipapi.co/json/')
                .then(r => r.json())
                .then(data => {
                    var country = data.country_code;
                    if (!country) return;
                    var map = acsw_params.country_map || {};
                    var targetCurrency = map[country];
                    if (targetCurrency && acsw_params.supported.includes(targetCurrency)) {
                        if (!getCookie('acsw_currency')) {
                            console.log('ACSW auto detected:', country, '->', targetCurrency);
                            setCookie('acsw_currency', targetCurrency, 365);
                            localStorage.setItem('acsw_currency', targetCurrency);
                            if (!sessionStorage.getItem('acsw_geo_reloaded')) {
                                sessionStorage.setItem('acsw_geo_reloaded', '1');
                                reloadWithCurrency(targetCurrency);
                            }
                        }
                    }
                })
                .catch(function(e){
                    console.log('ACSW geo fallback failed', e);
                });
            }
        }

        // Inline select support
        $('#acsw-inline-select').on('change', function(){
            var cur = $(this).val();
            if (cur) setCurrency(cur);
        });

        // Escape key closes popup
        $(document).on('keydown', function(e){
            if (e.key === 'Escape' && $popup.hasClass('acsw-open')) {
                closePopup();
            }
        });
    });

})(jQuery);
