(function ($, Drupal) {
  Drupal.behaviors.scrollToCoronaPromo = {
    attach: function (context, settings) {

      if (window.location.pathname === '/admin/people/permissions') {

      
        const params = new URLSearchParams(window.location.search);
        const selector = params.get('scroll');

        if (selector) {
          var $row = $('tr[data-drupal-selector="' + selector + '"]', context);
          if ($row.length) {
            $('html, body').animate({
              scrollTop: $row.offset().top - 200
            }, 600);
            $row.css('background-color', '#90E0EF');
            console.log('Scroll al permiso:', selector);
          }
        }
      }
    }
  };
})(jQuery, Drupal);
