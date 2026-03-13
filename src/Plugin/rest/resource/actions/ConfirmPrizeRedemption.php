<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Plugin\rest\resource\actions;

use Drupal\whatsapp_controller_functions_michelob_corona_bot\AppRepository;
use Drupal\rest\ModifiedResourceResponse;
use Drupal\rest\Plugin\ResourceBase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirm Prize Redemption.
 *
 * @RestResource(
 *   id = "confirm_prize_redemption",
 *   label = @Translation("Confirm Prize Redemption"),
 *   serialization_class = "",
 *   uri_paths = {
 *     "create" = "/api/corona-michelob/prize/confirm"
 *   }
 * )
 */
class ConfirmPrizeRedemption extends ResourceBase {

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
   * Confirma la redención de un premio por parte de un usuario.
   */
  public function post($data)
  {
    $copy = \Drupal::config('michelob_corona_bot_endpoint_copy.settings');

    if (empty($data['phone']) || empty($data['code']) || empty($data['redeemed_at']) || !isset($data['prize_id'])) {
      return new ModifiedResourceResponse([
        'status' => FALSE,
        'message' => $copy->get('confirm_prize__missing_params') ?: 'Faltan parámetros requeridos (phone, code, redeemed_at, prize_id).',
        'code_message' => $copy->get('confirm_prize__missing_params__code_message') ?: 'MISSING_PARAMS',
      ], 400);
    }

    $request = \Drupal::request();
    $config = \Drupal::config('michelob_corona_bot_config_general.settings');
    $valid_api_key = $config->get('api_key');
    $provided_api_key = $request->headers->get('api-key') ?? $request->headers->get('x-api-key') ?? $request->query->get('api_key');

    if (!empty($valid_api_key) && $provided_api_key !== $valid_api_key) {
      return new ModifiedResourceResponse([
        'status' => FALSE,
        'message' => $copy->get('confirm_prize__api_key_invalid') ?: 'Acceso denegado. API key inválida.',
        'code_message' => $copy->get('confirm_prize__api_key_invalid__code_message') ?: 'API_KEY_INVALID',
      ], 403);
    }

    $connection = \Drupal::database();

    try {
      $user = $connection->select('whatsapp_controller_functions_michelob_corona_bot_user', 'u')
        ->fields('u', ['id'])
        ->condition('phone', $data['phone'])
        ->execute()
        ->fetch();

      if (!$user) {
        return new ModifiedResourceResponse([
          'status' => FALSE,
          'message' => $copy->get('confirm_prize__user_not_found') ?: 'Usuario no encontrado.',
          'code_message' => $copy->get('confirm_prize__user_not_found__code_message') ?: 'USER_NOT_FOUND',
        ], 404);
      }

      $registry = $connection->select('michelob_corona_bot_code_registry', 'r')
        ->fields('r', ['id'])
        ->condition('code', $data['code'])
        ->condition('user_id', $user->id)
        ->execute()
        ->fetch();

      if (!$registry) {
        return new ModifiedResourceResponse([
          'status' => FALSE,
          'message' => $copy->get('confirm_prize__code_not_found') ?: 'Registro de código no encontrado para este usuario.',
          'code_message' => $copy->get('confirm_prize__code_not_found__code_message') ?: 'CODE_NOT_FOUND',
        ], 404);
      }

      $winner = $connection->select('michelob_corona_bot_winner', 'w')
        ->fields('w', ['id', 'status', 'redeemed_at', 'prize_id'])
        ->condition('code_registry_id', $registry->id)
        ->condition('user_id', $user->id)
        ->execute()
        ->fetch();

      if (!$winner) {
        return new ModifiedResourceResponse([
          'status' => FALSE,
          'message' => $copy->get('confirm_prize__prize_not_found') ?: 'No se encontró un premio asociado a este código/usuario.',
          'code_message' => $copy->get('confirm_prize__prize_not_found__code_message') ?: 'PRIZE_NOT_FOUND',
        ], 404);
      }

      if ((int) $winner->prize_id !== (int) $data['prize_id']) {
        return new ModifiedResourceResponse([
          'status' => FALSE,
          'message' => $copy->get('confirm_prize__prize_id_mismatch') ?: 'El prize_id proporcionado no coincide con el premio ganado por el usuario.',
          'code_message' => $copy->get('confirm_prize__prize_id_mismatch__code_message') ?: 'PRIZE_ID_MISMATCH',
        ], 400);
      }

      if ($winner->status == 1 && !empty($winner->redeemed_at)) {
        return new ModifiedResourceResponse([
          'status' => TRUE,
          'message' => $copy->get('confirm_prize__already_redeemed') ?: 'El premio ya había sido redimido.',
          'code_message' => $copy->get('confirm_prize__already_redeemed__code_message') ?: 'ALREADY_REDEEMED',
        ], 200);
      }

      $redeemedDateTime = new \DateTime($data['redeemed_at']);
      $formattedDate = $redeemedDateTime->format('Y-m-d H:i:s');

      $connection->update('michelob_corona_bot_winner')
        ->fields([
          'status' => 1,
          'redeemed_at' => $formattedDate,
        ])
        ->condition('id', $winner->id)
        ->execute();

      return new ModifiedResourceResponse([
        'status' => TRUE,
        'message' => $copy->get('confirm_prize__success') ?: 'Premio redimido exitosamente.',
        'code_message' => $copy->get('confirm_prize__success__code_message') ?: 'PRIZE_REDEEMED',
      ], 200);

    }
    catch (\Exception $e) {
      $this->logger->error('Error confirming prize redemption: @message', [
        '@message' => $e->getMessage(),
      ]);
      return new ModifiedResourceResponse([
        'status' => FALSE,
        'message' => $copy->get('confirm_prize__internal_error') ?: 'Error interno procesando la redención.',
        'code_message' => $copy->get('confirm_prize__internal_error__code_message') ?: 'INTERNAL_ERROR',
      ], 500);
    }
  }

}
