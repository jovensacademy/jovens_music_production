/* Jovens Academy Admin — synchronous pre-paint initializer (CSP 'self' compliant, prevents theme/sidebar FOUC). */
(function () {
    'use strict';
    var root = document.documentElement;
    try {
        var savedTheme = localStorage.getItem('ja_admin_theme');
        if (savedTheme === 'light' || savedTheme === 'dark') {
            root.setAttribute('data-theme', savedTheme);
            document.cookie = 'ja_admin_theme=' + savedTheme + '; path=/; max-age=31536000; SameSite=Lax';
        }
        var savedSidebar = localStorage.getItem('ja_admin_sidebar');
        if (savedSidebar === 'collapsed' || savedSidebar === 'expanded') {
            root.setAttribute('data-sidebar', savedSidebar);
            document.cookie = 'ja_admin_sidebar=' + savedSidebar + '; path=/; max-age=31536000; SameSite=Lax';
        }
    } catch (e) {}
})();
