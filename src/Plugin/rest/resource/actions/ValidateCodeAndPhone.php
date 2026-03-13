<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Plugin\rest\resource\actions;

use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\CodeService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\CityPostalCodeCoverageService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\AppRepository;
use Drupal\rest\ModifiedResourceResponse;
use Drupal\rest\Plugin\ResourceBase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Validate Code and Phone.
 *
 * Endpoint unificado que valida un código, crea el usuario si no existe,
 * registra/quema el código y aplica los límites diarios.
 *
 * @RestResource(
 *   id = "validate_code_and_phone",
 *   label = @Translation("Validate Code and Phone"),
 *   serialization_class = "",
 *   uri_paths = {
 *     "create" = "/api/corona-michelob/code/validate"
 *   }
 * )
 */
class ValidateCodeAndPhone extends ResourceBase {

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
   * Valida un código, crea usuario si no existe, registra y quema el código.
   */
  public function post($data)
  {
    $request = \Drupal::request();
    $config = \Drupal::config('michelob_corona_bot_config_general.settings');
    $copy = \Drupal::config('michelob_corona_bot_endpoint_copy.settings');
    $valid_api_key = $config->get('api_key');
    $provided_api_key = $request->headers->get('api-key') ?? $request->headers->get('x-api-key') ?? ($data['api_key'] ?? '');

    // 1. Validar API key.
    if (empty($valid_api_key) || $provided_api_key !== $valid_api_key) {
      return new ModifiedResourceResponse([
        'valid' => FALSE,
        'already_used' => FALSE,
        'postal_code' => NULL,
        'user_id' => NULL,
        'message' => $copy->get('validate_code__api_key_invalid') ?: 'Acceso denegado. API key inválida.',
        'code_message' => $copy->get('validate_code__api_key_invalid__code_message') ?: 'API_KEY_INVALID',
      ], 403);
    }

    // 2. Validar parámetros requeridos.
    $code = $data['code'] ?? NULL;
    $phone = $data['phone'] ?? NULL;
    $postal_code = $data['postal_code'] ?? NULL;

    if (empty($code) || empty($phone) || empty($postal_code)) {
      return new ModifiedResourceResponse([
        'valid' => FALSE,
        'already_used' => FALSE,
        'postal_code' => NULL,
        'user_id' => NULL,
        'message' => $copy->get('validate_code__missing_params') ?: 'Missing required parameters (code, phone, postal_code)',
        'code_message' => $copy->get('validate_code__missing_params__code_message') ?: 'MISSING_PARAMS',
      ], 400);
    }

    // 3. Validar que el código postal tenga cobertura.
    $cpStatus = CityPostalCodeCoverageService::existeCodigoPostal($postal_code);
    if ($cpStatus !== 2) {
      return new ModifiedResourceResponse([
        'valid' => FALSE,
        'already_used' => FALSE,
        'postal_code' => $postal_code,
        'user_id' => NULL,
        'message' => $copy->get('validate_code__postal_code_no_coverage') ?: 'Postal code not in coverage',
        'code_message' => $copy->get('validate_code__postal_code_no_coverage__code_message') ?: 'POSTAL_CODE_NO_COVERAGE',
      ], 200);
    }

    // 4. Buscar o crear usuario.
    $db = \Drupal::database();
    $user = $db->select('whatsapp_controller_functions_michelob_corona_bot_user', 'u')
      ->fields('u', ['id', 'is_blocked', 'postal_code'])
      ->condition('phone', $phone)
      ->execute()
      ->fetchObject();

    $user_id = NULL;

    if (!$user) {
      // Obtener la ciudad desde el código postal.
      $cpData = CityPostalCodeCoverageService::obtenerPorCodigoPostal($postal_code);
      $city = $cpData['city'] ?? '';

      // Crear usuario nuevo.
      try {
        $user_id = $db->insert('whatsapp_controller_functions_michelob_corona_bot_user')
          ->fields([
            'phone' => trim($phone),
            'origin_record' => 'api',
            'city' => trim($city),
            'postal_code' => trim($postal_code),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
          ])
          ->execute();
      }
      catch (\Exception $e) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
          ->error('Error creating user in ValidateCodeAndPhone: @error', ['@error' => $e->getMessage()]);
        return new ModifiedResourceResponse([
          'valid' => FALSE,
          'already_used' => FALSE,
          'postal_code' => $postal_code,
          'user_id' => NULL,
          'message' => $copy->get('validate_code__error_creating_user') ?: 'Error creating user',
          'code_message' => $copy->get('validate_code__error_creating_user__code_message') ?: 'ERROR_CREATING_USER',
        ], 500);
      }
    }
    else {
      $user_id = $user->id;

      // Verificar si el usuario está bloqueado.
      if (!empty($user->is_blocked)) {
        return new ModifiedResourceResponse([
          'valid' => FALSE,
          'already_used' => FALSE,
          'postal_code' => $user->postal_code ?? $postal_code,
          'user_id' => (int) $user_id,
          'message' => $copy->get('validate_code__user_blocked') ?: 'El usuario se encuentra bloqueado y no puede participar.',
          'code_message' => $copy->get('validate_code__user_blocked__code_message') ?: 'USER_BLOCKED',
        ], 403);
      }
    }

    // 5. Registrar código (valida, quema, aplica límites).
    $registroStatus = CodeService::registrarCodigo($code, $user_id);

    $valid = FALSE;
    $already_used = FALSE;
    $message = '';
    $code_message = '';
    $http_code = 200;

    switch ($registroStatus) {
      case 6:
        $valid = TRUE;
        $message = $copy->get('validate_code__success') ?: 'OK';
        $code_message = $copy->get('validate_code__success__code_message') ?: 'CODE_VALID';
        break;

      case 2:
        $message = $copy->get('validate_code__daily_limit') ?: 'Daily code limit reached';
        $code_message = $copy->get('validate_code__daily_limit__code_message') ?: 'DAILY_LIMIT_REACHED';
        break;

      case 3:
        $message = $copy->get('validate_code__too_many_attempts') ?: 'Too many failed attempts. Try again later.';
        $code_message = $copy->get('validate_code__too_many_attempts__code_message') ?: 'TOO_MANY_ATTEMPTS';
        break;

      case 4:
        $already_used = TRUE;
        $message = $copy->get('validate_code__already_used') ?: 'Code already used';
        $code_message = $copy->get('validate_code__already_used__code_message') ?: 'CODE_ALREADY_USED';
        break;

      case 5:
        $message = $copy->get('validate_code__invalid_code') ?: 'Invalid code';
        $code_message = $copy->get('validate_code__invalid_code__code_message') ?: 'INVALID_CODE';
        break;

      case 7:
        $message = $copy->get('validate_code__user_blocked') ?: 'El usuario se encuentra bloqueado y no puede participar.';
        $code_message = $copy->get('validate_code__user_blocked__code_message') ?: 'USER_BLOCKED';
        $http_code = 403;
        break;

      default:
        $message = $copy->get('validate_code__error_validating') ?: 'Error validating code';
        $code_message = $copy->get('validate_code__error_validating__code_message') ?: 'ERROR_VALIDATING';
        $http_code = 500;
        break;
    }

    return new ModifiedResourceResponse([
      'valid' => $valid,
      'already_used' => $already_used,
      'postal_code' => $postal_code,
      'user_id' => (int) $user_id,
      'message' => $message,
      'code_message' => $code_message,
    ], $http_code);
  }

}
