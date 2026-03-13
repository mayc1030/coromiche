<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

/**
 * Servicio de usuarios del chatbot Michelob Corona.
 *
 * Registro en 2 pasos:
 * - Paso 1: fecha nacimiento, código postal, legales (2 checks).
 * - Paso 2: nombre, apellido, correo, género.
 * El campo info_completa indica si completó el paso 2.
 */
class UserService {

  const TABLE = 'whatsapp_controller_functions_michelob_corona_bot_user';

  /**
   * Valida si existe un usuario por teléfono.
   *
   * Códigos de retorno (para el bot):
   * - 1: Error (excepción o parámetro inválido).
   * - 2: Usuario SÍ está registrado (existe en la tabla).
   * - 3: Usuario NO está registrado.
   *
   * @param string|null $fromPhone
   *   Número de teléfono.
   * @param string|null $typebot
   *   Identificador del typebot (compatibilidad de firma).
   *
   * @return int
   *   1 = error, 2 = existe, 3 = no registrado.
   */
  public static function validateUserPhone($fromPhone = NULL, $typebot = NULL)
  {
    try {
      if (empty($fromPhone) || !is_string($fromPhone)) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('Validación usuario: teléfono vacío o inválido.');
        return 1;
      }

      $phone = trim($fromPhone);
      $id = \Drupal::database()->select(self::TABLE, 'u')
        ->fields('u', ['id', 'info_completed', 'origin_record'])
        ->condition('phone', $phone)
        ->execute()
        ->fetch();

      if (!$id) {
        return 2;
      }

      if ($id->origin_record == 'api' && $id->info_completed == 0) {
        return 2;
      }

      // Save config user_id.
      $keyStoredData = "WP_Phone_$phone";
      $configRelevantData = $typebot === 'main'
        ? 'whatsapp_cloud_api_150.storingRelevantData'
        : 'whatsapp_cloud_api_150.storingRelevantData_' . $typebot . '_' . $phone;
      $storingEditableConfig = \Drupal::configFactory()->getEditable($configRelevantData);
      $existing = $storingEditableConfig->get($keyStoredData);
      $existing['users_field_data']['user_id'] = $id->id;
      $storingEditableConfig->set($keyStoredData, $existing)->save();
      return 3;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Excepción en usuarioPorTelefono: @error para teléfono: @phone', [
        '@error' => $e->getMessage(),
        '@phone' => $fromPhone ?? '',
      ]);
      return 1;
    }
  }

  /**
   * Procesa y valida los datos del flow de registro de usuario.
   */
  public static function processDataFlowOne($variables, $fromPhone = NULL, $typebot = NULL) {
    try {
      // Verificar que existe el campo flow_json.
      if (!isset($variables['users_field_data']['flow_json'])) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Campo flow_json no encontrado para teléfono: @phone', ['@phone' => $fromPhone]);
        return 4;
      }

      $flowJson = $variables['users_field_data']['flow_json'];
      $flowData = json_decode($flowJson, TRUE);

      if (!$flowData) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al decodificar flow_json para teléfono: @phone', ['@phone' => $fromPhone]);
        return 4;
      }

      // Extraer datos del flow.
      $city = $flowData['screen_0_ciudad'] ?? '';
      $aceptaTyC = $flowData['screen_0_tyc'];
      $autorizaDatos = $flowData['screen_0_pyp'];
      $contact = $flowData['screen_0_contact'] ?? FALSE;

      // Validar que todos los campos requeridos estén presentes.
      if (empty($city)) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Datos incompletos en flow para teléfono: @phone', ['@phone' => $fromPhone]);
        return 4;
      }

      // Llamar servicio para obtener el codigo postal.
      $postalCode = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.citypostalfilter')->obtenerPorCiudad($city);
      if (empty($postalCode) || (empty($postalCode[0]) && empty($postalCode[0]['postal_code']))) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al obtener el codigo postal para la ciudad: @city', ['city' => $city]);
        return 4;
      }
      $postalCode = $postalCode[0]['postal_code'];

      // Configuracion ciudad que bloquea.
      $config = \Drupal::config('michelob_corona_bot_config_general.settings');
      $cityBlocked = $config->get('city_blocked') ?? 'torreón';
      $cityBlocked = explode(',', $cityBlocked);
      $cityBlocked = array_map('trim', $cityBlocked);
      if (in_array($city, $cityBlocked)) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Ciudad bloqueada: @city', ['city' => $city]);
        return 2;
      }

      // Verificar si el usuario ya existe.
      $usuarioExistente = \Drupal::database()->select(self::TABLE, 'w')
        ->fields('w', ['id'])
        ->condition('phone', $fromPhone)
        ->execute()
        ->fetchField();

      if ($usuarioExistente && $usuarioExistente->origin_record == 'tada' && $usuarioExistente->info_completed == 1 || $usuarioExistente->origin_record == 'whatsapp' && $usuarioExistente->info_completed == 1) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Usuario ya registrado: @phone', ['@phone' => $fromPhone]);
        return 1;
      }

      if ($usuarioExistente && $usuarioExistente->origin_record == 'tada' && $usuarioExistente->info_completed == 0) {
        $resultado = \Drupal::database()->update(self::TABLE)
          ->fields([
            'info_completed' => 1,
            'city' => trim($city),
            'postal_code' => trim($postalCode),
            'legales_1' => $aceptaTyC ? 1 : 0,
            'legales_2' => $autorizaDatos ? 1 : 0,
            'contact' => $contact ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
          ])
          ->condition('phone', $fromPhone)
          ->execute();
      }
      else {
        // Insertar nuevo usuario.
        $resultado = \Drupal::database()->insert(self::TABLE)
          ->fields([
            'phone' => $fromPhone,
            'origin_record' => 'whatsapp',
            'info_completed' => 1,
            'city' => trim($city),
            'postal_code' => trim($postalCode),
            'legales_1' => $aceptaTyC ? 1 : 0,
            'legales_2' => $autorizaDatos ? 1 : 0,
            'contact' => $contact ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
          ])
          ->execute();
      }

      // Envio de cdp.
      $cdpFields = [
       // "abi_firstname" => $nombre,
       // "abi_lastname" => $apellido,
        "abi_phone" => $fromPhone,
       // "abi_city" => $ciudad,
        "abi_interests" => '{}',
        "abi_tcpp" => TRUE,
        "abi_marketingactivation" => TRUE,
        "abi_textoptin" => TRUE,
        "abi_emailoptin" => FALSE,
        "abi_optin_call" => FALSE,
        "abi_optin_extra_hours" => FALSE,
      ];

      // $campaign = $config->get('campaign_cdp');

      // $cdp = new SendCDP("", 'col', 'cervezapoker.com', "Poker", $campaign, $campaign, $cdpFields);
      // $cdp->sendCDP(TRUE, TRUE, NULL);

      if ($resultado) {
        // Registro exitoso.
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Usuario registrado exitosamente: @phone', ['@phone' => $fromPhone]);

        // Save config user_id.
        $keyStoredData = "WP_Phone_$fromPhone";
        $configRelevantData = $typebot === 'main'
          ? 'whatsapp_cloud_api_150.storingRelevantData'
          : 'whatsapp_cloud_api_150.storingRelevantData_' . $typebot . '_' . $fromPhone;
        $storingEditableConfig = \Drupal::configFactory()->getEditable($configRelevantData);
        $existing = $storingEditableConfig->get($keyStoredData);
        $existing['users_field_data']['user_id'] = $resultado;
        $storingEditableConfig->set($keyStoredData, $existing)->save();
        return 3;
      }
      else {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al insertar usuario: @phone', ['@phone' => $fromPhone]);
        return 4;
      }

    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Excepción en procesarDatosFlowRegistro: @error para teléfono: @phone', [
        '@error' => $e->getMessage(),
        '@phone' => $fromPhone
      ]);
      return 1;
    }
  }

  /**
   * Procesa y valida los datos del segundo formulario de registro (paso 2).
   *
   * Lee los datos desde users_field_data.flow_json_2 y actualiza el usuario
   * con nombre, apellido, email y género. Marca info_completed = 2.
   *
   * Códigos de retorno (para el bot):
   * - 1: Error en la ejecución o usuario no encontrado.
   * - 2: Datos guardados correctamente.
   * - 3: El email ya está registrado por otro usuario.
   * - 4: Usuario menor de edad.
   *
   * @param array $variables
   *   Contexto del flujo (payload).
   * @param string|null $fromPhone
   *   Número de teléfono del usuario.
   * @param string|null $typebot
   *   Identificador del typebot (compatibilidad de firma).
   *
   * @return int
   *   1 = error, 2 = guardado correctamente, 3 = email ya registrado.
   */
  public static function processDataFlowTwo($variables, $fromPhone = NULL, $typebot = NULL) {
    try {
      if (empty($fromPhone) || !is_string($fromPhone)) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('processDataFlowTwo: teléfono vacío o inválido.');
        return 1;
      }

      if (!isset($variables['users_field_data']['flow_json_2'])) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Campo flow_json_2 no encontrado para teléfono: @phone', ['@phone' => $fromPhone]);
        return 1;
      }

      $flowJson = $variables['users_field_data']['flow_json_2'];
      $flowData = json_decode($flowJson, TRUE);

      if (!$flowData) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al decodificar flow_json_2 para teléfono: @phone', ['@phone' => $fromPhone]);
        return 1;
      }

      $name = trim($flowData['name'] ?? '');
      $lastname = trim($flowData['lastname'] ?? '');
      $email = trim($flowData['email'] ?? '');
      $gender = trim($flowData['gender'] ?? '');
      $birthdate = trim($flowData['birthdate'] ?? '');

      if (empty($name) || empty($lastname) || empty($email) || empty($birthdate)) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Datos incompletos en flow_json_2 para teléfono: @phone', ['@phone' => $fromPhone]);
        return 1;
      }

      // Validar edad mínima.
      $config = \Drupal::config('michelob_corona_bot_config_general.settings');
      $ageEnabled = $config->get('minimum_age') ?? 18;
      $dateBirthday = new \DateTime($birthdate);
      $dateToday = new \DateTime();
      $intervalo = $dateToday->diff($dateBirthday);

      if ($intervalo->invert == 0 || $intervalo->y < $ageEnabled) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Usuario menor de edad en paso 2: @phone, edad: @age', [
          '@phone' => $fromPhone,
          '@age' => $intervalo->y,
        ]);
        return 4;
      }

      // Verificar si el email ya está registrado por otro usuario.
      $emailExists = \Drupal::database()->select(self::TABLE, 'u')
        ->fields('u', ['id'])
        ->condition('email', $email)
        ->condition('phone', trim($fromPhone), '<>')
        ->execute()
        ->fetchField();

      if ($emailExists) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Email ya registrado por otro usuario: @email para teléfono: @phone', [
          '@email' => $email,
          '@phone' => $fromPhone,
        ]);
        return 3;
      }

      // Verificar que el usuario existe.
      $userId = \Drupal::database()->select(self::TABLE, 'u')
        ->fields('u', ['id'])
        ->condition('phone', trim($fromPhone))
        ->execute()
        ->fetchField();

      if (!$userId) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('processDataFlowTwo: usuario no encontrado para teléfono: @phone', ['@phone' => $fromPhone]);
        return 1;
      }

      // Actualizar datos del paso 2 y marcar info_completed = 2.
      $resultado = \Drupal::database()->update(self::TABLE)
        ->fields([
          'name' => $name,
          'lastname' => $lastname,
          'email' => $email,
          'gender' => $gender,
          'birthdate' => $birthdate,
          'info_completed' => 2,
          'updated_at' => date('Y-m-d H:i:s'),
        ])
        ->condition('phone', trim($fromPhone))
        ->execute();

      if ($resultado !== FALSE) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Paso 2 completado para: @phone', ['@phone' => $fromPhone]);
        return 2;
      }
      else {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al actualizar usuario paso 2: @phone', ['@phone' => $fromPhone]);
        return 1;
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Excepción en processDataFlowTwo: @error para teléfono: @phone', [
        '@error' => $e->getMessage(),
        '@phone' => $fromPhone ?? '',
      ]);
      return 1;
    }
  }

  /**
   * Valida si el usuario tiene información completa (paso 2 completado).
   *
   * Códigos de retorno (para el bot):
   * - 1: Error o usuario no existe.
   * - 2: Info completa (paso 2 hecho: nombre, apellido, correo, género).
   * - 3: Registro incompleto (solo paso 1).
   *
   * @param string|null $fromPhone
   *   Número de teléfono.
   *
   * @return int
   *   1 = error o no existe, 2 = info completa, 3 = solo paso 1.
   */
  public static function validarInfoCompleta($fromPhone) {
    try {
      if (empty($fromPhone) || !is_string($fromPhone)) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('validarInfoCompleta: teléfono vacío o inválido.');
        return 1;
      }

      $user = \Drupal::database()->select(self::TABLE, 'u')
        ->fields('u', ['id', 'info_completed'])
        ->condition('phone', trim($fromPhone))
        ->execute()
        ->fetch();

      if (!$user) {
        return 1;
      }

      return (int) $user->info_completed === 1 ? 3 : 2;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('validarInfoCompleta: @error', ['@error' => $e->getMessage()]);
      return 1;
    }
  }

  /**
   * Indica si el usuario tiene información completa (paso 2 completado).
   *
   * @param string|null $fromPhone
   *   Número de teléfono.
   *
   * @return bool
   *   TRUE si info_completa = 1.
   */
  public static function tieneInfoCompleta($fromPhone) {
    return self::validarInfoCompleta($fromPhone) === 2;
  }

  /**
   * Obtiene un registro de usuario por teléfono.
   *
   * @param string $fromPhone
   *   Número de teléfono.
   *
   * @return object|null
   *   Objeto con los campos del registro o NULL.
   */
  public static function obtenerUsuario($fromPhone) {
    try {
      return \Drupal::database()->select(self::TABLE, 'u')
        ->fields('u')
        ->condition('phone', trim($fromPhone))
        ->execute()
        ->fetch();
    }
    catch (\Exception $e) {
      return NULL;
    }
  }

}
