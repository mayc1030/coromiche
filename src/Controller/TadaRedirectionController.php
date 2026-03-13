<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\Request;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Class TadaRedirectionController.
 *
 * Handles intelligent redirection for TADÁ app vs WhatsApp.
 */
class TadaRedirectionController extends ControllerBase {

  /**
   * The logger factory.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected $logger;

  /**
   * Constructs a TadaRedirectionController object.
   *
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   */
  public function __construct(LoggerChannelFactoryInterface $logger_factory) {
    $this->logger = $logger_factory->get('whatsapp_controller_functions_michelob_corona_bot');
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('logger.factory')
    );
  }

  /**
   * Evaluates the device and renders the redirection template.
   */
  public function redirectUser(Request $request) {
    $userAgent = $request->headers->get('User-Agent');
    $source = $request->query->get('source', 'unknown');

    // Recolectar parámetros para mantener tracking de campaña.
    $queryParams = $request->query->all();

    // Validar si el dispositivo es móvil.
    $isMobile = $this->isMobile($userAgent);

    // Registro de eventos.
    if ($isMobile) {
      if ($source === 'qr') {
        $this->logger->info('Acceso vía QR detectado (Mobile). Parámetros: @params', ['@params' => json_encode($queryParams)]);
      }
      elseif ($source === 'banner') {
        $this->logger->info('Acceso vía banner detectado (Mobile). Parámetros: @params', ['@params' => json_encode($queryParams)]);
      }
      else {
        $this->logger->info('Acceso vía @source detectado (Mobile). Parámetros: @params', [
          '@source' => $source,
          '@params' => json_encode($queryParams)
]
            );
      }
    }
    else {
      $this->logger->info('Acceso desde desktop detectado. Origen: @source', ['@source' => $source]);
    }

    // Configuración de los links desde la config general.
    $config = $this->config('michelob_corona_bot_config_general.settings');
    $tadaDeepLink = $config->get('redencion_multicanal_tada_deep_link');
    $whatsappBotNumber = $config->get('whatsapp_bot_number');
    $whatsappFallbackUrl = "https://wa.me/{$whatsappBotNumber}";

    return [
      '#theme' => 'tada_redirection',
      '#is_mobile' => $isMobile,
      '#tada_deep_link' => $tadaDeepLink,
      '#whatsapp_fallback_url' => $whatsappFallbackUrl,
      '#campaign_params' => $queryParams,
      '#source' => $source,
      '#cache' => [
    // No cachear debido a la dependencia en el User-Agent y Query Params.
        'max-age' => 0,
      ],
    ];
  }

  /**
   * Helper para determinar si el User-Agent pertenece a un móvil.
   *
   * @param string $userAgent
   *   El string del User-Agent.
   *
   * @return bool
   *   TRUE si es origen móvil, FALSE si no lo es coo un Desktop.
   */
  private function isMobile($userAgent) {
    if (empty($userAgent)) {
      return FALSE;
    }
    return preg_match("/(android|avantgo|blackberry|bolt|boost|cricket|docomo|fone|hiptop|mini|mobi|palm|phone|pie|tablet|up\.browser|up\.link|webos|wos)/i", $userAgent) === 1;
  }

}
