<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;

/**
 * {@inheritdoc}
 */
class DashboardController extends ControllerBase {

  /**
   * {@inheritdoc}
   */
  public function dashboard()
  {
    $build['intro'] = [
      '#markup' => '<h2>Panel principal 🚀</h2><p>Desde aquí puedes gestionar las funciones del módulo.</p>',
    ];

    $build['quick_links'] = [
      '#theme' => 'item_list',
      '#title' => $this->t('Accesos rápidos'),
      '#items' => [
        Link::fromTextAndUrl('Gestión de Premios', Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.prize_list'))->toRenderable(),
        Link::fromTextAndUrl('Carga de Códigos', Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.upload_csv_codes'))->toRenderable(),
        Link::fromTextAndUrl('Configurar Ciudades, Codigos Postales, Coberturas', Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.city_postalcode_coverage'))->toRenderable(),
        Link::fromTextAndUrl('Configuracion General', Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.config_general'))->toRenderable(),
        Link::fromTextAndUrl('Test de Servicios', Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.test_form'))->toRenderable(),
      ],
    ];
    $build['documentation'] = [
      '#theme' => 'item_list',
      '#title' => $this->t('Documentación'),
      '#items' => [
        Link::fromTextAndUrl(
          'Ir a página',
          Url::fromUri('internal:/admin/help/whatsapp_controller_functions_michelob_corona_bot')
        )->toRenderable(),
      ],
    ];

    return $build;
  }

}
