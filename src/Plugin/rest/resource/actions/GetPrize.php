<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Plugin\rest\resource\actions;

use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\UserService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\AppRepository;
use Drupal\rest\ModifiedResourceResponse;
use Drupal\rest\Plugin\ResourceBase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Get Prize for a User.
 *
 * @RestResource(
 *   id = "get_prize",
 *   label = @Translation("Get Prize"),
 *   serialization_class = "",
 *   uri_paths = {
 *     "canonical" = "/api/corona-michelob/user/prize"
 *   }
 * )
 */
class GetPrize extends ResourceBase {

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
    parent::__construct(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $serializer_formats,
      $logger
    );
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
   * Obtiene y evalúa el premio asignado a un usuario.
   */
  public function get(Request $request)
  {
    $copy = \Drupal::config('michelob_corona_bot_endpoint_copy.settings');

    try {
      $phone = $request->query->get('phone') ?? $request->query->get('telefono');

      if (empty($phone)) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('get_prize__missing_phone') ?: 'Error: Falta el parámetro "phone" o "telefono".',
          'code_message' => $copy->get('get_prize__missing_phone__code_message') ?: 'MISSING_PHONE',
        ], 400);
      }

      // Validar API Key.
      $config = \Drupal::config('michelob_corona_bot_config_general.settings');
      $valid_api_key = $config->get('api_key');
      $provided_api_key = $request->headers->get('api-key') ?? $request->headers->get('x-api-key') ?? $request->query->get('api_key');

      if (!empty($valid_api_key) && $provided_api_key !== $valid_api_key) {
        return new ModifiedResourceResponse([
          'response' => 403,
          'message' => $copy->get('get_prize__api_key_invalid') ?: 'Acceso denegado. API key inválida.',
          'code_message' => $copy->get('get_prize__api_key_invalid__code_message') ?: 'API_KEY_INVALID',
        ], 403);
      }

      $user = UserService::obtenerUsuario($phone);

      if (!$user) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('get_prize__user_not_found') ?: 'Error: Usuario no encontrado.',
          'code_message' => $copy->get('get_prize__user_not_found__code_message') ?: 'USER_NOT_FOUND',
        ], 404);
      }

      $prizeService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.prize');
      $evaluation_result = $prizeService->evaluatePrizeForUsers($user->id);

      $response_code = $evaluation_result['response'] ?? 1;

      if ($response_code === 1) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('get_prize__no_prize_eligible') ?: 'Error: No es posible asignar un premio debido a que el usuario no tiene trivia pendiente ganada o está incompleto.',
          'code_message' => $copy->get('get_prize__no_prize_eligible__code_message') ?: 'NO_PRIZE_ELIGIBLE',
        ], 200);
      }

      // Si respondió 2 (ganó premio válido) o 3 (premio consolación)
      if (in_array($response_code, [2, 3])) {
        $response_data = [
          'response' => $response_code,
          'message' => $copy->get('get_prize__success') ?: 'Éxito',
          'code_message' => $copy->get('get_prize__success__code_message') ?: 'PRIZE_ASSIGNED',
        ];

        if ($user->origin_record === 'api') {
          $response_data['type'] = $evaluation_result['type'] ?? ($evaluation_result['premio'][0]['type'] ?? '');
          $response_data['phone'] = $phone;

          $formatted_prizes = [];
          if (!empty($evaluation_result['premio'])) {
            foreach ($evaluation_result['premio'] as $p) {
              $formatted_prizes[] = [
                'prize_id' => $p['prize_id'] ?? NULL,
                'name' => $p['name'],
                'type' => $p['type'] ?? '',
                'category' => $p['category'] ?? '',
              ];
            }
          }
          $response_data['prize'] = $formatted_prizes;
        }
        else {
          $response_data['phone'] = $phone;
          $response_data['prize'] = $evaluation_result['premio'] ?? [];
        }

        return new ModifiedResourceResponse($response_data, 200);
      }

      // Si respondió 4 (no ganó nada / suerte para la próxima)
      return new ModifiedResourceResponse([
        'response' => 4,
        'message' => $copy->get('get_prize__no_prize_won') ?: 'El usuario no obtuvo ningún premio en esta ocasión.',
        'code_message' => $copy->get('get_prize__no_prize_won__code_message') ?: 'NO_PRIZE_WON',
        'phone' => $phone,
        'prize' => [],
      ], 200);

    }
    catch (\Exception $e) {
      $this->logger->error('Error GetPrize API: @error', ['@error' => $e->getMessage()]);
      return new ModifiedResourceResponse([
        'response' => 1,
        'message' => $copy->get('get_prize__exception') ?: 'Excepción no controlada obteniendo premio.',
        'code_message' => $copy->get('get_prize__exception__code_message') ?: 'EXCEPTION',
      ], 500);
    }
  }

}
