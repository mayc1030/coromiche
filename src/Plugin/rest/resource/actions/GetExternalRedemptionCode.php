<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Plugin\rest\resource\actions;

use Drupal\whatsapp_controller_functions_michelob_corona_bot\AppRepository;
use Drupal\rest\ModifiedResourceResponse;
use Drupal\rest\Plugin\ResourceBase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Get External Redemption Code.
 *
 * @RestResource(
 *   id = "get_external_redemption_code",
 *   label = @Translation("Get External Redemption Code"),
 *   serialization_class = "",
 *   uri_paths = {
 *     "create" = "/api/corona-michelob/prize/redeem-external"
 *   }
 * )
 */
class GetExternalRedemptionCode extends ResourceBase {

  /**
   * Repository.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\AppRepository
   */
  protected $repository;

  /**
   * {@inheritdoc}
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    array $serializer_formats,
    LoggerInterface $logger,
    AppRepository $repository
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $serializer_formats, $logger);
    $this->repository = $repository;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition)
  {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->getParameter('serializer.formats'),
      $container->get('logger.factory')->get('rest'),
      $container->get('whatsapp_controller_functions_michelob_corona_bot.repository')
    );
  }

  /**
   * Obtiene un código de redención desde un proveedor externo (Modelorama / Oxxo).
   */
  public function post($data)
  {
    $copy = \Drupal::config('michelob_corona_bot_endpoint_copy.settings');

    try {
      $request = \Drupal::request();

      // Validar API Key.
      $config = \Drupal::config('michelob_corona_bot_config_general.settings');
      $valid_api_key = $config->get('api_key');
      $provided_api_key = $request->headers->get('api-key') ?? $request->headers->get('x-api-key') ?? ($data['api_key'] ?? '');

      if (!empty($valid_api_key) && $provided_api_key !== $valid_api_key) {
        return new ModifiedResourceResponse([
          'response' => 403,
          'message' => $copy->get('external_code__api_key_invalid') ?: 'Acceso denegado. API key inválida.',
          'code_message' => $copy->get('external_code__api_key_invalid__code_message') ?: 'API_KEY_INVALID',
        ], 403);
      }

      $phone = $data['phone'] ?? '';
      $code = $data['code'] ?? '';
      $prize_id = $data['prize_id'] ?? '';
      $redemption_channel = $data['redemption_channel'] ?? '';

      if (empty($phone) || empty($code) || empty($prize_id) || empty($redemption_channel)) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('external_code__missing_params') ?: 'Error: Faltan parámetros obligatorios (phone, code, prize_id, redemption_channel).',
          'code_message' => $copy->get('external_code__missing_params__code_message') ?: 'MISSING_PARAMS',
        ], 400);
      }

      $redemption_channel = strtolower($redemption_channel);
      $response_data = [];

      if ($redemption_channel === 'modelorama') {
        $response_data = [
          'prize_id' => $prize_id,
          'redemption_channel' => 'modelorama',
          'redemption_type' => 'qr_code',
          'redemption_data' => 'https://modelorama.example.com/redeem/' . urlencode($code),
          'redemption_image_url' => 'https://api.corona.example.com/qr/' . urlencode($code) . '.png',
        ];
      }
      elseif ($redemption_channel === 'oxxo') {
        $response_data = [
          'prize_id' => $prize_id,
          'redemption_channel' => 'oxxo',
          'redemption_type' => 'barcode',
          'redemption_data' => '7501234567890',
          'redemption_image_url' => 'https://api.corona.example.com/barcode/7501234567890.png',
        ];
      }
      else {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('external_code__invalid_channel') ?: 'Error: redemption_channel no válido. Debe ser "modelorama" u "oxxo".',
          'code_message' => $copy->get('external_code__invalid_channel__code_message') ?: 'INVALID_CHANNEL',
        ], 400);
      }

      return new ModifiedResourceResponse($response_data, 200);

    }
    catch (\Exception $e) {
      $this->logger->error('Error GetExternalRedemptionCode API: @error', ['@error' => $e->getMessage()]);
      return new ModifiedResourceResponse([
        'response' => 1,
        'message' => $copy->get('external_code__exception') ?: 'Excepción no controlada obteniendo código de redención externo.',
        'code_message' => $copy->get('external_code__exception__code_message') ?: 'EXCEPTION',
      ], 500);
    }
  }

}
