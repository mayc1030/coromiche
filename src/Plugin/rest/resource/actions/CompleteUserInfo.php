<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Plugin\rest\resource\actions;

use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\UserService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\AppRepository;
use Drupal\rest\ModifiedResourceResponse;
use Drupal\rest\Plugin\ResourceBase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Complete User Info.
 *
 * Recibe datos personales (name, lastname, email, gender) y actualiza
 * el usuario con info_completed = 2.
 *
 * @RestResource(
 *   id = "complete_user_info",
 *   label = @Translation("Complete User Info"),
 *   serialization_class = "",
 *   uri_paths = {
 *     "create" = "/api/corona-michelob/user/complete-info"
 *   }
 * )
 */
class CompleteUserInfo extends ResourceBase {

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
   * Completa la información personal del usuario (paso 2).
   */
  public function post($data)
  {
    $copy = \Drupal::config('michelob_corona_bot_endpoint_copy.settings');

    try {
      $request = \Drupal::request();

      // 1. Validar API Key.
      $config = \Drupal::config('michelob_corona_bot_config_general.settings');
      $valid_api_key = $config->get('api_key');
      $provided_api_key = $request->headers->get('api-key') ?? $request->headers->get('x-api-key') ?? ($data['api_key'] ?? '');

      if (empty($valid_api_key) || $provided_api_key !== $valid_api_key) {
        return new ModifiedResourceResponse([
          'status' => FALSE,
          'message' => $copy->get('complete_info__api_key_invalid') ?: 'Acceso denegado. API key inválida.',
          'code_message' => $copy->get('complete_info__api_key_invalid__code_message') ?: 'API_KEY_INVALID',
        ], 403);
      }

      // 2. Validar parámetros requeridos.
      $phone = $data['phone'] ?? NULL;
      $name = $data['name'] ?? NULL;
      $lastname = $data['lastname'] ?? NULL;
      $email = $data['email'] ?? NULL;
      $gender = $data['gender'] ?? NULL;

      if (empty($phone) || empty($name) || empty($lastname) || empty($email) || empty($gender)) {
        return new ModifiedResourceResponse([
          'status' => FALSE,
          'message' => $copy->get('complete_info__missing_params') ?: 'Faltan parámetros requeridos (phone, name, lastname, email, gender).',
          'code_message' => $copy->get('complete_info__missing_params__code_message') ?: 'MISSING_PARAMS',
        ], 400);
      }

      // 3. Buscar usuario por teléfono.
      $user = UserService::obtenerUsuario($phone);

      if (!$user) {
        return new ModifiedResourceResponse([
          'status' => FALSE,
          'message' => $copy->get('complete_info__user_not_found') ?: 'Usuario no encontrado.',
          'code_message' => $copy->get('complete_info__user_not_found__code_message') ?: 'USER_NOT_FOUND',
        ], 404);
      }

      // 4. Verificar si ya tiene info completa (info_completed >= 2).
      if ((int) $user->info_completed >= 2) {
        return new ModifiedResourceResponse([
          'status' => TRUE,
          'message' => $copy->get('complete_info__already_completed') ?: 'El usuario ya tiene la información completa.',
          'code_message' => $copy->get('complete_info__already_completed__code_message') ?: 'ALREADY_COMPLETED',
          'user_id' => (int) $user->id,
        ], 200);
      }

      // 5. Verificar que el email no esté en uso por otro usuario.
      $db = \Drupal::database();
      $emailExists = $db->select('whatsapp_controller_functions_michelob_corona_bot_user', 'u')
        ->fields('u', ['id'])
        ->condition('email', trim($email))
        ->condition('phone', trim($phone), '<>')
        ->execute()
        ->fetchField();

      if ($emailExists) {
        return new ModifiedResourceResponse([
          'status' => FALSE,
          'message' => $copy->get('complete_info__email_exists') ?: 'El email ya está registrado por otro usuario.',
          'code_message' => $copy->get('complete_info__email_exists__code_message') ?: 'EMAIL_ALREADY_EXISTS',
        ], 400);
      }

      // 6. Actualizar datos del usuario y setear info_completed = 2.
      $db->update('whatsapp_controller_functions_michelob_corona_bot_user')
        ->fields([
          'name' => trim($name),
          'lastname' => trim($lastname),
          'email' => trim($email),
          'gender' => trim($gender),
          'info_completed' => 2,
          'updated_at' => date('Y-m-d H:i:s'),
        ])
        ->condition('phone', trim($phone))
        ->execute();

      return new ModifiedResourceResponse([
        'status' => TRUE,
        'message' => $copy->get('complete_info__success') ?: 'Información del usuario completada exitosamente.',
        'code_message' => $copy->get('complete_info__success__code_message') ?: 'INFO_COMPLETED',
        'user_id' => (int) $user->id,
      ], 200);

    }
    catch (\Exception $e) {
      $this->logger->error('Error CompleteUserInfo API: @error', ['@error' => $e->getMessage()]);
      return new ModifiedResourceResponse([
        'status' => FALSE,
        'message' => $copy->get('complete_info__error') ?: 'Error interno procesando la información.',
        'code_message' => $copy->get('complete_info__error__code_message') ?: 'INTERNAL_ERROR',
      ], 500);
    }
  }

}
