<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Plugin\rest\resource\actions;

use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\UserService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\AppRepository;
use Drupal\rest\ModifiedResourceResponse;
use Drupal\rest\Plugin\ResourceBase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * List Redeemed Codes and Prizes by User.
 *
 * @RestResource(
 *   id = "list_redeemed_codes_and_prize_by_user",
 *   label = @Translation("List Redeemed Codes and Prizes by User"),
 *   serialization_class = "",
 *   uri_paths = {
 *     "canonical" = "/api/corona-michelob/user/prizes"
 *   }
 * )
 */
class ListRedeemedCodesAndPrizesByUser extends ResourceBase {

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
   * Obtiene todos los códigos y premios redimidos por el usuario.
   */
  public function get(Request $request)
  {
    $copy = \Drupal::config('michelob_corona_bot_endpoint_copy.settings');

    try {
      $phone = $request->query->get('phone');

      if (empty($phone)) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('list_codes__missing_phone') ?: 'Error: Falta el parámetro "phone".',
          'code_message' => $copy->get('list_codes__missing_phone__code_message') ?: 'MISSING_PHONE',
        ], 400);
      }

      // Validar API Key.
      $config = \Drupal::config('michelob_corona_bot_config_general.settings');
      $valid_api_key = $config->get('api_key');
      $provided_api_key = $request->headers->get('api-key') ?? $request->headers->get('x-api-key') ?? $request->query->get('api_key');

      if (!empty($valid_api_key) && $provided_api_key !== $valid_api_key) {
        return new ModifiedResourceResponse([
          'response' => 403,
          'message' => $copy->get('list_codes__api_key_invalid') ?: 'Acceso denegado. API key inválida.',
          'code_message' => $copy->get('list_codes__api_key_invalid__code_message') ?: 'API_KEY_INVALID',
        ], 403);
      }

      $user = UserService::obtenerUsuario($phone);

      if (!$user) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('list_codes__user_not_found') ?: 'Error: Usuario no encontrado.',
          'code_message' => $copy->get('list_codes__user_not_found__code_message') ?: 'USER_NOT_FOUND',
        ], 404);
      }

      $database = \Drupal::database();

      // Obtener todos los códigos del usuario.
      $query = $database->select('michelob_corona_bot_code_registry', 'cr');
      $query->condition('cr.user_id', $user->id);
      $query->fields('cr', ['id', 'code', 'created_at']);

      $query->leftJoin('michelob_corona_bot_winner', 'w', 'cr.id = w.code_registry_id');
      $query->fields('w', ['prize_id', 'prize_name', 'prize_type', 'status', 'redeemed_at', 'expires_at', 'created_at']);

      $query->leftJoin('michelob_corona_bot_prize', 'p', 'w.prize_id = p.id');

      $query->orderBy('cr.created_at', 'DESC');

      $results = $query->execute()->fetchAll();

      $redeemed_codes = [];

      foreach ($results as $row) {
        $has_prize = !empty($row->prize_id);

        $code_item = [
          'code' => $row->code,
          'prize_id' => $has_prize ? 'prz_' . $row->prize_id : NULL,
          'prize_name' => $has_prize ? $row->prize_name : NULL,
          'prize_type' => $has_prize ? $row->prize_type : NULL,
          'code_status' => 'burned',
          'prize_status' => $has_prize ? ($row->status == 1 ? 'redeemed' : ($row->status == 2 ? 'expired' : 'assigned')) : 'none',
          'burned_at' => $row->created_at ? gmdate('Y-m-d\TH:i:s\Z', strtotime($row->created_at)) : NULL,
          'redeemed_at' => ($has_prize && !empty($row->redeemed_at)) ? gmdate('Y-m-d\TH:i:s\Z', strtotime($row->redeemed_at)) : NULL,
          'expires_at' => ($has_prize && !empty($row->expires_at)) ? gmdate('Y-m-d\TH:i:s\Z', strtotime($row->expires_at)) : NULL,
        ];

        $redeemed_codes[] = $code_item;
      }

      return new ModifiedResourceResponse([
        'phone' => $phone,
        'redeemed_codes' => $redeemed_codes,
      ], 200);

    }
    catch (\Exception $e) {
      $this->logger->error('Error ListRedeemedCodes API: @error', ['@error' => $e->getMessage()]);
      return new ModifiedResourceResponse([
        'response' => 1,
        'message' => $copy->get('list_codes__exception') ?: 'Excepción no controlada listando códigos.',
        'code_message' => $copy->get('list_codes__exception__code_message') ?: 'EXCEPTION',
      ], 500);
    }
  }

}
