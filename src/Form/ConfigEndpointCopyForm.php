<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Formulario para administrar los textos/copy de respuesta de los endpoints.
 */
class ConfigEndpointCopyForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'michelob_corona_bot_config_endpoint_copy';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['michelob_corona_bot_endpoint_copy.settings'];
  }

  /**
   * Helper: crea un par de campos (message + code_message) para un caso.
   */
  private function buildCopyFieldPair(array &$parent, $config, string $prefix, string $field, string $label, string $default_message, string $default_code_message) {
    $parent[$field . '__message'] = [
      '#type' => 'textfield',
      '#title' => $this->t('@label — message', ['@label' => $label]),
      '#default_value' => $config->get($prefix . '__' . $field) ?: $default_message,
      '#maxlength' => 512,
    ];
    $parent[$field . '__code_message'] = [
      '#type' => 'textfield',
      '#title' => $this->t('@label — code_message', ['@label' => $label]),
      '#default_value' => $config->get($prefix . '__' . $field . '__code_message') ?: $default_code_message,
      '#maxlength' => 255,
      '#description' => $this->t('Código corto identificador para este caso.'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('michelob_corona_bot_endpoint_copy.settings');

    $form['elements'] = [
      '#type' => 'vertical_tabs',
    ];

    // =========================================================================
    // TAB 1: Validate Code and Phone.
    // =========================================================================
    $form['validate_code'] = [
      '#type' => 'details',
      '#title' => $this->t('Validate Code and Phone'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'api_key_invalid', 'API Key inválida', 'Acceso denegado. API key inválida.', 'API_KEY_INVALID');
    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'missing_params', 'Faltan parámetros', 'Missing code, phone or postal_code parameter', 'MISSING_PARAMS');
    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'postal_code_no_coverage', 'Código postal sin cobertura', 'Postal code not in coverage', 'POSTAL_CODE_NO_COVERAGE');
    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'error_creating_user', 'Error creando usuario', 'Error creating user', 'ERROR_CREATING_USER');
    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'user_blocked', 'Usuario bloqueado', 'El usuario se encuentra bloqueado y no puede participar.', 'USER_BLOCKED');
    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'success', 'Código válido (éxito)', 'OK', 'CODE_VALID');
    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'daily_limit', 'Límite diario alcanzado', 'Daily code limit reached', 'DAILY_LIMIT_REACHED');
    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'too_many_attempts', 'Demasiados intentos fallidos', 'Too many failed attempts. Try again later.', 'TOO_MANY_ATTEMPTS');
    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'already_used', 'Código ya usado', 'Code already used', 'CODE_ALREADY_USED');
    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'invalid_code', 'Código inválido', 'Invalid code', 'INVALID_CODE');
    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'error_validating', 'Error validando código', 'Error validating code', 'ERROR_VALIDATING');
    $this->buildCopyFieldPair($form['validate_code'], $config, 'validate_code', 'underage', 'Menor de edad', 'El usuario no cumple con la edad mínima requerida.', 'UNDERAGE');

    // =========================================================================
    // TAB 2: Confirm Prize Redemption.
    // =========================================================================
    $form['confirm_prize'] = [
      '#type' => 'details',
      '#title' => $this->t('Confirm Prize Redemption'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $this->buildCopyFieldPair($form['confirm_prize'], $config, 'confirm_prize', 'missing_params', 'Faltan parámetros', 'Faltan parámetros requeridos (phone, code, redeemed_at, prize_id).', 'MISSING_PARAMS');
    $this->buildCopyFieldPair($form['confirm_prize'], $config, 'confirm_prize', 'api_key_invalid', 'API Key inválida', 'Acceso denegado. API key inválida.', 'API_KEY_INVALID');
    $this->buildCopyFieldPair($form['confirm_prize'], $config, 'confirm_prize', 'user_not_found', 'Usuario no encontrado', 'Usuario no encontrado.', 'USER_NOT_FOUND');
    $this->buildCopyFieldPair($form['confirm_prize'], $config, 'confirm_prize', 'code_not_found', 'Código no encontrado', 'Registro de código no encontrado para este usuario.', 'CODE_NOT_FOUND');
    $this->buildCopyFieldPair($form['confirm_prize'], $config, 'confirm_prize', 'prize_not_found', 'Premio no encontrado', 'No se encontró un premio asociado a este código/usuario.', 'PRIZE_NOT_FOUND');
    $this->buildCopyFieldPair($form['confirm_prize'], $config, 'confirm_prize', 'prize_id_mismatch', 'Prize ID no coincide', 'El prize_id proporcionado no coincide con el premio ganado por el usuario.', 'PRIZE_ID_MISMATCH');
    $this->buildCopyFieldPair($form['confirm_prize'], $config, 'confirm_prize', 'already_redeemed', 'Ya redimido', 'El premio ya había sido redimido.', 'ALREADY_REDEEMED');
    $this->buildCopyFieldPair($form['confirm_prize'], $config, 'confirm_prize', 'success', 'Redención exitosa', 'Premio redimido exitosamente.', 'PRIZE_REDEEMED');
    $this->buildCopyFieldPair($form['confirm_prize'], $config, 'confirm_prize', 'internal_error', 'Error interno', 'Error interno procesando la redención.', 'INTERNAL_ERROR');

    // =========================================================================
    // TAB 3: Get External Redemption Code.
    // =========================================================================
    $form['external_code'] = [
      '#type' => 'details',
      '#title' => $this->t('Get External Redemption Code'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $this->buildCopyFieldPair($form['external_code'], $config, 'external_code', 'api_key_invalid', 'API Key inválida', 'Acceso denegado. API key inválida.', 'API_KEY_INVALID');
    $this->buildCopyFieldPair($form['external_code'], $config, 'external_code', 'missing_params', 'Faltan parámetros', 'Error: Faltan parámetros obligatorios (phone, code, prize_id, redemption_channel).', 'MISSING_PARAMS');
    $this->buildCopyFieldPair($form['external_code'], $config, 'external_code', 'invalid_channel', 'Canal inválido', 'Error: redemption_channel no válido. Debe ser "modelorama" u "oxxo".', 'INVALID_CHANNEL');
    $this->buildCopyFieldPair($form['external_code'], $config, 'external_code', 'exception', 'Excepción general', 'Excepción no controlada obteniendo código de redención externo.', 'EXCEPTION');

    // =========================================================================
    // TAB 4: Get Prize.
    // =========================================================================
    $form['get_prize'] = [
      '#type' => 'details',
      '#title' => $this->t('Get Prize'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $this->buildCopyFieldPair($form['get_prize'], $config, 'get_prize', 'missing_phone', 'Falta teléfono', 'Error: Falta el parámetro "phone" o "telefono".', 'MISSING_PHONE');
    $this->buildCopyFieldPair($form['get_prize'], $config, 'get_prize', 'api_key_invalid', 'API Key inválida', 'Acceso denegado. API key inválida.', 'API_KEY_INVALID');
    $this->buildCopyFieldPair($form['get_prize'], $config, 'get_prize', 'user_not_found', 'Usuario no encontrado', 'Error: Usuario no encontrado.', 'USER_NOT_FOUND');
    $this->buildCopyFieldPair($form['get_prize'], $config, 'get_prize', 'no_prize_eligible', 'Sin premio elegible', 'Error: No es posible asignar un premio debido a que el usuario no tiene trivia pendiente ganada o está incompleto.', 'NO_PRIZE_ELIGIBLE');
    $this->buildCopyFieldPair($form['get_prize'], $config, 'get_prize', 'success', 'Éxito', 'Éxito', 'PRIZE_ASSIGNED');
    $this->buildCopyFieldPair($form['get_prize'], $config, 'get_prize', 'no_prize_won', 'No ganó premio', 'El usuario no obtuvo ningún premio en esta ocasión.', 'NO_PRIZE_WON');
    $this->buildCopyFieldPair($form['get_prize'], $config, 'get_prize', 'exception', 'Excepción general', 'Excepción no controlada obteniendo premio.', 'EXCEPTION');

    // =========================================================================
    // TAB 5: Get Trivia.
    // =========================================================================
    $form['get_trivia'] = [
      '#type' => 'details',
      '#title' => $this->t('Get Trivia'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $this->buildCopyFieldPair($form['get_trivia'], $config, 'get_trivia', 'api_key_invalid', 'API Key inválida', 'Acceso denegado. API key inválida.', 'API_KEY_INVALID');
    $this->buildCopyFieldPair($form['get_trivia'], $config, 'get_trivia', 'missing_phone', 'Falta teléfono', 'Error: Falta el parámetro de teléfono.', 'MISSING_PHONE');
    $this->buildCopyFieldPair($form['get_trivia'], $config, 'get_trivia', 'user_not_found', 'Usuario no encontrado', 'Error: Usuario no encontrado.', 'USER_NOT_FOUND');
    $this->buildCopyFieldPair($form['get_trivia'], $config, 'get_trivia', 'success', 'Trivia asignada', 'Éxito: Trivia asignada correctamente.', 'TRIVIA_ASSIGNED');
    $this->buildCopyFieldPair($form['get_trivia'], $config, 'get_trivia', 'no_pending', 'Sin trivia pendiente', 'Aviso: No hay trivia pendiente o el usuario ya la respondió.', 'NO_PENDING_TRIVIA');
    $this->buildCopyFieldPair($form['get_trivia'], $config, 'get_trivia', 'general_error', 'Error general', 'Error general al intentar obtener la trivia.', 'GENERAL_ERROR');
    $this->buildCopyFieldPair($form['get_trivia'], $config, 'get_trivia', 'exception', 'Excepción general', 'Excepción no controlada en el servicio de Trivia.', 'EXCEPTION');

    // =========================================================================
    // TAB 6: List Participating Stores Near User.
    // =========================================================================
    $form['stores'] = [
      '#type' => 'details',
      '#title' => $this->t('List Stores Near User'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $this->buildCopyFieldPair($form['stores'], $config, 'stores', 'api_key_invalid', 'API Key inválida', 'Acceso denegado. API key inválida.', 'API_KEY_INVALID');
    $this->buildCopyFieldPair($form['stores'], $config, 'stores', 'missing_location', 'Falta ubicación', 'Either lat/lng or address must be provided.', 'MISSING_LOCATION');
    $this->buildCopyFieldPair($form['stores'], $config, 'stores', 'maps_key_missing', 'API Key de Google Maps no configurada', 'Google Maps API key is not configured.', 'MAPS_KEY_MISSING');
    $this->buildCopyFieldPair($form['stores'], $config, 'stores', 'geocode_failed', 'Geocodificación fallida', 'Could not geocode the provided address.', 'GEOCODE_FAILED');
    $this->buildCopyFieldPair($form['stores'], $config, 'stores', 'geocode_error', 'Error de geocodificación', 'Failed to connect to geocoding service.', 'GEOCODE_ERROR');
    $this->buildCopyFieldPair($form['stores'], $config, 'stores', 'exception', 'Excepción general', 'An unexpected error occurred.', 'EXCEPTION');

    // =========================================================================
    // TAB 7: List Redeemed Codes and Prizes by User.
    // =========================================================================
    $form['list_codes'] = [
      '#type' => 'details',
      '#title' => $this->t('List Redeemed Codes'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $this->buildCopyFieldPair($form['list_codes'], $config, 'list_codes', 'missing_phone', 'Falta teléfono', 'Error: Falta el parámetro "phone".', 'MISSING_PHONE');
    $this->buildCopyFieldPair($form['list_codes'], $config, 'list_codes', 'api_key_invalid', 'API Key inválida', 'Acceso denegado. API key inválida.', 'API_KEY_INVALID');
    $this->buildCopyFieldPair($form['list_codes'], $config, 'list_codes', 'user_not_found', 'Usuario no encontrado', 'Error: Usuario no encontrado.', 'USER_NOT_FOUND');
    $this->buildCopyFieldPair($form['list_codes'], $config, 'list_codes', 'exception', 'Excepción general', 'Excepción no controlada listando códigos.', 'EXCEPTION');

    // =========================================================================
    // TAB 8: Validate Trivia Answer.
    // =========================================================================
    $form['trivia_answer'] = [
      '#type' => 'details',
      '#title' => $this->t('Validate Trivia Answer'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $this->buildCopyFieldPair($form['trivia_answer'], $config, 'trivia_answer', 'api_key_invalid', 'API Key inválida', 'Acceso denegado. API key inválida.', 'API_KEY_INVALID');
    $this->buildCopyFieldPair($form['trivia_answer'], $config, 'trivia_answer', 'missing_params', 'Faltan parámetros', 'Error: Faltan parámetros obligatorios (phone, question_id, answer_id).', 'MISSING_PARAMS');
    $this->buildCopyFieldPair($form['trivia_answer'], $config, 'trivia_answer', 'user_not_found', 'Usuario no encontrado', 'Error: Usuario no encontrado.', 'USER_NOT_FOUND');
    $this->buildCopyFieldPair($form['trivia_answer'], $config, 'trivia_answer', 'general_error', 'Error general', 'Error general al validar la respuesta.', 'GENERAL_ERROR');
    $this->buildCopyFieldPair($form['trivia_answer'], $config, 'trivia_answer', 'no_valid_attempt', 'Sin intento válido', 'El usuario no tiene un intento válido en la trivia.', 'NO_VALID_ATTEMPT');
    $this->buildCopyFieldPair($form['trivia_answer'], $config, 'trivia_answer', 'incorrect', 'Respuesta incorrecta', 'Respuesta incorrecta.', 'INCORRECT_ANSWER');
    $this->buildCopyFieldPair($form['trivia_answer'], $config, 'trivia_answer', 'correct', 'Respuesta correcta', 'Respuesta correcta.', 'CORRECT_ANSWER');
    $this->buildCopyFieldPair($form['trivia_answer'], $config, 'trivia_answer', 'unknown', 'Estado desconocido', 'Estado desconocido.', 'UNKNOWN_STATUS');
    $this->buildCopyFieldPair($form['trivia_answer'], $config, 'trivia_answer', 'exception', 'Excepción general', 'Excepción no controlada en la validación de Trivia.', 'EXCEPTION');

    // =========================================================================
    // TAB 9: Complete User Info.
    // =========================================================================
    $form['complete_info'] = [
      '#type' => 'details',
      '#title' => $this->t('Complete User Info'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $this->buildCopyFieldPair($form['complete_info'], $config, 'complete_info', 'api_key_invalid', 'API Key inválida', 'Acceso denegado. API key inválida.', 'API_KEY_INVALID');
    $this->buildCopyFieldPair($form['complete_info'], $config, 'complete_info', 'missing_params', 'Faltan parámetros', 'Faltan parámetros requeridos (phone, name, lastname, email, gender).', 'MISSING_PARAMS');
    $this->buildCopyFieldPair($form['complete_info'], $config, 'complete_info', 'user_not_found', 'Usuario no encontrado', 'Usuario no encontrado.', 'USER_NOT_FOUND');
    $this->buildCopyFieldPair($form['complete_info'], $config, 'complete_info', 'already_completed', 'Info ya completa', 'El usuario ya tiene la información completa.', 'ALREADY_COMPLETED');
    $this->buildCopyFieldPair($form['complete_info'], $config, 'complete_info', 'email_exists', 'Email ya registrado', 'El email ya está registrado por otro usuario.', 'EMAIL_ALREADY_EXISTS');
    $this->buildCopyFieldPair($form['complete_info'], $config, 'complete_info', 'success', 'Éxito', 'Información del usuario completada exitosamente.', 'INFO_COMPLETED');
    $this->buildCopyFieldPair($form['complete_info'], $config, 'complete_info', 'error', 'Error interno', 'Error interno procesando la información.', 'INTERNAL_ERROR');
    // =========================================================================
    // TAB 10: Validate Trivia And Get Prize.
    // =========================================================================
    $form['trivia_and_prize'] = [
      '#type' => 'details',
      '#title' => $this->t('Validate Trivia And Get Prize'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $this->buildCopyFieldPair($form['trivia_and_prize'], $config, 'trivia_and_prize', 'api_key_invalid', 'API Key inválida', 'Acceso denegado. API key inválida.', 'API_KEY_INVALID');
    $this->buildCopyFieldPair($form['trivia_and_prize'], $config, 'trivia_and_prize', 'missing_params', 'Faltan parámetros', 'Error: Faltan parámetros obligatorios (phone, question_id, answer_id).', 'MISSING_PARAMS');
    $this->buildCopyFieldPair($form['trivia_and_prize'], $config, 'trivia_and_prize', 'user_not_found', 'Usuario no encontrado', 'Error: Usuario no encontrado.', 'USER_NOT_FOUND');
    $this->buildCopyFieldPair($form['trivia_and_prize'], $config, 'trivia_and_prize', 'general_error', 'Error general', 'Error general al validar la respuesta.', 'GENERAL_ERROR');
    $this->buildCopyFieldPair($form['trivia_and_prize'], $config, 'trivia_and_prize', 'no_valid_attempt', 'Sin intento válido', 'El usuario no tiene un intento válido en la trivia.', 'NO_VALID_ATTEMPT');
    $this->buildCopyFieldPair($form['trivia_and_prize'], $config, 'trivia_and_prize', 'incorrect', 'Respuesta incorrecta', 'Respuesta incorrecta.', 'INCORRECT_ANSWER');
    $this->buildCopyFieldPair($form['trivia_and_prize'], $config, 'trivia_and_prize', 'no_prize_eligible', 'Sin premio elegible', 'Error: No es posible asignar un premio debido a que el usuario no tiene trivia pendiente ganada o está incompleto.', 'NO_PRIZE_ELIGIBLE');
    $this->buildCopyFieldPair($form['trivia_and_prize'], $config, 'trivia_and_prize', 'success_prize', 'Premio asignado (Éxito)', 'Éxito', 'PRIZE_ASSIGNED');
    $this->buildCopyFieldPair($form['trivia_and_prize'], $config, 'trivia_and_prize', 'no_prize_won', 'No ganó premio', 'El usuario no obtuvo ningún premio en esta ocasión.', 'NO_PRIZE_WON');
    $this->buildCopyFieldPair($form['trivia_and_prize'], $config, 'trivia_and_prize', 'unknown', 'Estado desconocido', 'Estado desconocido.', 'UNKNOWN_STATUS');
    $this->buildCopyFieldPair($form['trivia_and_prize'], $config, 'trivia_and_prize', 'exception', 'Excepción general', 'Excepción no controlada en validación de trivia y asignación de premio.', 'EXCEPTION');

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $config = $this->config('michelob_corona_bot_endpoint_copy.settings');

    // Mapeo: tab_key => [campo => config_key].
    $tabs = [
      'validate_code' => [
        'api_key_invalid',
        'missing_params',
        'postal_code_no_coverage',
        'error_creating_user',
        'user_blocked',
        'success',
        'daily_limit',
        'too_many_attempts',
        'already_used',
        'invalid_code',
        'error_validating',
        'underage',
      ],
      'confirm_prize' => [
        'missing_params',
        'api_key_invalid',
        'user_not_found',
        'code_not_found',
        'prize_not_found',
        'prize_id_mismatch',
        'already_redeemed',
        'success',
        'internal_error',
      ],
      'external_code' => [
        'api_key_invalid',
        'missing_params',
        'invalid_channel',
        'exception',
      ],
      'get_prize' => [
        'missing_phone',
        'api_key_invalid',
        'user_not_found',
        'no_prize_eligible',
        'success',
        'no_prize_won',
        'exception',
      ],
      'get_trivia' => [
        'api_key_invalid',
        'missing_phone',
        'user_not_found',
        'success',
        'no_pending',
        'general_error',
        'exception',
      ],
      'stores' => [
        'api_key_invalid',
        'missing_location',
        'maps_key_missing',
        'geocode_failed',
        'geocode_error',
        'exception',
      ],
      'list_codes' => [
        'missing_phone',
        'api_key_invalid',
        'user_not_found',
        'exception',
      ],
      'trivia_answer' => [
        'api_key_invalid',
        'missing_params',
        'user_not_found',
        'general_error',
        'no_valid_attempt',
        'incorrect',
        'correct',
        'unknown',
        'exception',
      ],
      'complete_info' => [
        'api_key_invalid',
        'missing_params',
        'user_not_found',
        'already_completed',
        'email_exists',
        'success',
        'error',
      ],
      'trivia_and_prize' => [
        'api_key_invalid',
        'missing_params',
        'user_not_found',
        'general_error',
        'no_valid_attempt',
        'incorrect',
        'no_prize_eligible',
        'success_prize',
        'no_prize_won',
        'unknown',
        'exception',
      ],
    ];

    foreach ($tabs as $tab_key => $fields) {
      $tab_values = $form_state->getValue($tab_key);
      foreach ($fields as $field_key) {
        // Guardar message.
        $config_key_msg = $tab_key . '__' . $field_key;
        $config->set($config_key_msg, $tab_values[$field_key . '__message'] ?? '');
        // Guardar code_message.
        $config_key_code = $tab_key . '__' . $field_key . '__code_message';
        $config->set($config_key_code, $tab_values[$field_key . '__code_message'] ?? '');
      }
    }

    $config->save();

    parent::submitForm($form, $form_state);
  }

}
