(function (Drupal, once) {
  Drupal.behaviors.helpTabs = {
    attach: function (context) {
      console.log("Comportamiento helpTabs iniciado"); 

      once('help-tabs', '.help-tabs-nav li', context).forEach((tab) => {
        console.log("Tab detectado:", tab); 

        tab.addEventListener('click', function () {
          const container = tab.closest('.help-tabs-container');

          container.querySelectorAll('.help-tabs-nav li').forEach((el) =>
            el.classList.remove('active')
          );
          container.querySelectorAll('.help-tabs-content .tab').forEach((el) =>
            el.classList.remove('active')
          );

          tab.classList.add('active');
          const target = tab.getAttribute('data-tab');
          container.querySelector('#tab-' + target).classList.add('active');
        });
      });
    }
  };
})(Drupal, once);
