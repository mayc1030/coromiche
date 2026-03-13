<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Controller;

use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\UserService;
use Drupal\Core\Controller\ControllerBase;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\UserLimitsService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\CodeService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\PrizeService;

/**
 * Controlador para el chatbot Michelob Corona (WhatsApp).
 *
 * Funciones estáticas para ser invocadas desde el flujo del bot.
 * Validación por teléfono: 1 = error, 2 = usuario existe, 3 = no registrado.
 */
class MichelobCoronaBotController extends ControllerBase {

  /**
   * Valida si existe un usuario por teléfono (llama al servicio).
   *
   * Respuesta numérica para el bot:
   * - 1: Error (excepción o teléfono inválido).
   * - 2: Usuario SÍ está registrado.
   * - 3: Usuario NO está registrado.
   *
   * @param array $variables
   *   Contexto del flujo (payload).
   * @param string|null $fromPhone
   *   Número de teléfono del usuario.
   * @param string|null $typebot
   *   Identificador del typebot (compatibilidad de firma).
   *
   * @return int
   *   1 = error, 2 = existe, 3 = no registrado.
   */
  public static function validateUserPhone(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
    )
  {
    return UserService::validateUserPhone($fromPhone, $typebot);
  }

  /**
   * Procesa y valida los datos del flow de registro de usuario.
   */
  public static function registerFlowOne(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
    )
  {
    return UserService::processDataFlowOne($variables, $fromPhone, $typebot);
  }

  /**
   * Validate Limit codes today.
   */
  public static function validateLimitCodesToday(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
    )
  {
    // user_id from variables.
    $user_id = $variables['users_field_data']['user_id'];
    if (empty($user_id)) {
      return 1;
    }

    UserLimitsService::saveConfigToSession($fromPhone, $typebot);

    return UserLimitsService::validateLimitCodesToday($user_id);
  }

  /**
   * Register code.
   */
  public static function registerCode(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
    )
  {

    $code = $variables['users_field_data']['code_user'];
    $user_id = $variables['users_field_data']['user_id'];

    if (empty($code) || empty($user_id)) {
      return 1;
    }

    return CodeService::registrarCodigo($code, $user_id);

  }

  /**
   * Obtiene la trivia asignada al usuario.
   *
   * Valida que el usuario tenga un código con trivia asignada (trivia_status=1),
   * obtiene la pregunta y opciones de respuesta.
   *
   * Retorna un array con la pregunta y opciones, o 1 en caso de error.
   */
  public static function getTriviaForUser(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
    )
  {
    // user_id from variables.
    $user_id = $variables['users_field_data']['user_id'];
    if (empty($user_id)) {
      // Loggear error específico sobre user_id faltante.
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('getTriviaForUser: user_id vacío. Variables: @variables', ['@variables' => json_encode($variables)]);
      return 1;
    }

    $triviaService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.trivia_service');
    return $triviaService->triviaUser($variables, $fromPhone, $typebot);
  }

  /**
   * User response to trivia.
   */
  public static function responseTriviaForUser(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
    )
  {
    try {
      $triviaService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.trivia_service');
      $trivia = $triviaService->responseTriviaForUser($variables, $fromPhone, $typebot);
      if (is_int($trivia)) {
        return $trivia;
      }

    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot')->error('responseTriviaForUser: @e', [
        '@e' => $e->getMessage(),
      ]);
    }

  }

  /**
   * Procesa el segundo formulario de registro (paso 2).
   *
   * Lee los datos desde users_field_data.flow_json_2 y actualiza el usuario
   * con nombre, apellido, email y género. Delega en UserService.
   *
   * Respuesta numérica para el bot:
   * - 1: Error en la ejecución o usuario no encontrado.
   * - 2: Datos guardados correctamente.
   * - 3: El email ya está registrado por otro usuario.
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
  public static function registerFlowTwo(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
  ) {
    return UserService::processDataFlowTwo($variables, $fromPhone, $typebot);
  }

  /**
   * Indica si el usuario completó el paso 2 (info_completa).
   *
   * Delega en UserService.
   * Retorno: 1 = error/sin registro, 2 = info completa, 3 = solo paso 1.
   *
   * @param array $variables
   *   Contexto del flujo.
   * @param string|null $fromPhone
   *   Teléfono.
   * @param string|null $typebot
   *   Typebot (compatibilidad de firma).
   *
   * @return int
   *   1 = error o no existe, 2 = info completa, 3 = registro incompleto.
   */
  public static function validarInfoCompleta(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
    )
  {
    date_default_timezone_set('America/Santo_Domingo');
    return UserService::validarInfoCompleta($fromPhone);
  }

  /**
   * Get prize for user.
   */
  public static function getPrizeForUser(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
    )
  {
    try {

      $user_id = $variables['users_field_data']['user_id'] ?? 1;
      if (empty($user_id)) {
        \Drupal::logger('michelob_corona_bot')->warning('getPrizeForUser: user_id is empty.');
        return 1;
      }
      $prizeService = \Drupal::service(
        'whatsapp_controller_functions_michelob_corona_bot.prize'
      );
      $prize = $prizeService->evaluatePrizeForUsers($user_id);
      $response = $prize['response'] ?? NULL;
      if (is_int($response)) {
        // Guardar el premio asignado al usuario (si es que se asignó alguno).
        $keyStoredData = "WP_Phone_$fromPhone";
        $configRelevantData = $typebot === 'main'
          ? 'whatsapp_cloud_api_150.storingRelevantData'
          : 'whatsapp_cloud_api_150.storingRelevantData_' . $typebot . '_' . $fromPhone;
        $storingEditableConfig = \Drupal::configFactory()->getEditable($configRelevantData);
        $existing = $storingEditableConfig->get($keyStoredData);
        $existing['prize_winner'] = $prize ?? NULL;
        foreach ($prize['premio'] as $key => $value) {
          $value['category'] = strtolower($value['category']);
          $existing['prize_coverage'][$value['category']] = $value['category'];
        }

        $storingEditableConfig->set($keyStoredData, $existing)->save();
        return $response;
      }
      // Loggear error específico sobre respuesta inesperada del servicio de premios.
      \Drupal::logger('michelob_corona_bot')
        ->error('getPrizeForUser: Respuesta inesperada del servicio de premios. User ID: @user_id, Respuesta: @response',
          ['@user_id' => $user_id, '@response' => json_encode($response)]);
      return 1;
    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot')->error(
        'getPrizeForUser: @e',
      ['@e' => $e->getMessage()]
      );
    }

    return 1;
  }

  /**
   * Get Coupons Modelorama.
   */
  public static function getCouponModelorama(){
    // Obtener el servicio mapeado desde el contenedor de Drupal.
    $bees_service = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.bees_coupon');
    // Definir parámetros (por ejemplo, el ID del WhatsApp del usuario)
    $id_usuario_whatsapp = '1234567890';
    $datos_extra = [
      'campaign_id' => 'MICHELOB_CORONA_PROMO_1',
    ];
    // Llamar al endpoint.
    $cupon_data = $bees_service->getCoupon($id_usuario_whatsapp, $datos_extra);
    if ($cupon_data) {
      // Aquí la lógica asumiendo que el Swagger devuelve { "codigo": "ABCDEF123", ... }
      // $codigo_conseguido = $cupon_data['codigo'];
      // enviar_mensaje_whatsapp($codigo_conseguido);
    }
    else {
      // Manejar el error, que la respuesta es NULL (puedes enviar un mensaje "intenta de nuevo").
    }
  }

  /**
   * Evalúa el tipo de premio para el usuario (premio directo, trivia o sin premio).
   */
  public static function getTypePrizeForUser(
  $variables,
  $fromPhone = NULL,
  $typebot = NULL,
  )
  {
    try {
      $prizeService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.prize');
      return $prizeService->evaluateTypePrizeForUser($variables);
    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot')->error(
        'getTypePrizeForUser: @e',
      ['@e' => $e->getMessage()]
      );
    }

    return 1;
  }

  /**
   * Recibe la selección del premio por defecto de un usuario.
   */
  public static function selectDefaultPrize(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
    )
  {
    try {
      $user_id = $variables['users_field_data']['user_id'] ?? NULL;
      // Obtener el nombre del premio de una variable recolectada por el bot.
      // Reemplaza 'selected_prize' por el nombre de tu variable en el TypeBot.
      $prize_name = $variables['selected_prize'] ?? NULL;

      if (empty($user_id) || empty($prize_name)) {
        return 1;
      }

      $prizeService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.prize');
      return $prizeService->setUserDefaultPrize($user_id, $prize_name);
    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot')->error(
        'selectDefaultPrize: @e',
      ['@e' => $e->getMessage()]
      );
    }

    return 1;
  }

}
