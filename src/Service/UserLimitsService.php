<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

/**
 * Servicio para controlar límites de usuario (códigos y premios).
 *
 * Los límites se validan POR DÍA. Cada día se crea un registro nuevo
 * para cada usuario, permitiendo que los contadores se reinicien diariamente.
 */
class UserLimitsService {

  const TABLE = 'michelob_corona_bot_limits_user';

  /**
   * Obtiene la fecha actual (YYYY-MM-DD).
   */
  private static function hoy(): string
  {
    return date('Y-m-d');
  }

  /**
   * Guarda los límites de configuración del módulo en la sesión del bot.
   */
  public static function saveConfigToSession($fromPhone, $typebot): void
  {
    $config = \Drupal::configFactory()->getEditable('michelob_corona_bot_config_general.settings');
    $limitCodeToday = $config->get('limit_codes') ?? 1;
    $failed_attempts_limit = $config->get('limit_failed_attempts') ?? 3;
    $block_time_minutes = $config->get('failed_attempts_block_amount') ?? 30;
    $limitCodesCampana = $config->get('limit_codes_campana') ?? 100;

    $keyStoredData = "WP_Phone_$fromPhone";
    $configRelevantData = $typebot === 'main'
      ? 'whatsapp_cloud_api_150.storingRelevantData'
      : 'whatsapp_cloud_api_150.storingRelevantData_' . $typebot . '_' . $fromPhone;
    $storingEditableConfig = \Drupal::configFactory()->getEditable($configRelevantData);
    $data = $storingEditableConfig->get($keyStoredData);
    $data['config_module'] = [
      'daily_code_limit' => $limitCodeToday,
      'failed_attempts_limit' => $failed_attempts_limit,
      'block_time_minutes' => $block_time_minutes,
      'limit_codes_campana' => $limitCodesCampana,
    ];
    $storingEditableConfig->set($keyStoredData, $data)->save();
  }

  /**
   * Validate Limit codes today.
   */
  public static function validateLimitCodesToday($user_id)
  {

    try {
      // Validate failed attempts.
      if (self::alcanzoLimiteIntentosFallidos($user_id)) {
        return 3;
      }

      if (!self::puedeRegistrarCodigo($user_id)) {
        return 2;
      }

      if (!self::puedeRegistrarCodigoCampana($user_id)) {
        return 4;
      }
      return 5;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('UserLimits validateLimitCodesToday: @error', ['@error' => $e->getMessage()]);
      return 1;
    }

  }

  /**
   * Verifica si existe registro de límites para un usuario HOY.
   *
   * Retornos:
   * - 1: Error
   * - 2: Existe (para el día de hoy)
   * - 3: No existe (para el día de hoy).
   */
  public static function existe($user_id)
  {
    try {
      if (empty($user_id)) {
        return 1;
      }

      $id = \Drupal::database()->select(self::TABLE, 'l')
        ->fields('l', ['id'])
        ->condition('user_id', (int) $user_id)
        ->condition('limit_date', self::hoy())
        ->execute()
        ->fetchField();

      return $id ? 2 : 3;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('UserLimits existe: @error', ['@error' => $e->getMessage()]);
      return 1;
    }
  }

  /**
   * Obtiene los límites de un usuario para HOY.
   */
  public static function obtener($user_id)
  {
    try {
      return \Drupal::database()->select(self::TABLE, 'l')
        ->fields('l')
        ->condition('user_id', (int) $user_id)
        ->condition('limit_date', self::hoy())
        ->execute()
        ->fetch();
    }
    catch (\Exception $e) {
      return NULL;
    }
  }

  /**
   * Crea el registro inicial de límites para el usuario para HOY.
   */
  public static function crear($user_id, $limit_codes = 0, $limit_wins = 0)
  {
    try {
      return \Drupal::database()->insert(self::TABLE)
        ->fields([
          'user_id' => (int) $user_id,
          'limit_codes' => (int) $limit_codes,
          'limit_wins' => (int) $limit_wins,
          'limit_date' => self::hoy(),
          'created_at' => date('Y-m-d H:i:s'),
          'updated_at' => date('Y-m-d H:i:s'),
        ])
        ->execute();
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('UserLimits crear: @error', ['@error' => $e->getMessage()]);
      return FALSE;
    }
  }

  /**
   * Incrementa el contador de códigos usados (registro de HOY).
   */
  public static function incrementarCodigos($user_id, $cantidad = 1)
  {
    try {
      return \Drupal::database()->update(self::TABLE)
        ->expression('limit_codes', 'limit_codes + :c', [':c' => (int) $cantidad])
        ->fields(['updated_at' => date('Y-m-d H:i:s')])
        ->condition('user_id', (int) $user_id)
        ->condition('limit_date', self::hoy())
        ->execute();
    }
    catch (\Exception $e) {
      return FALSE;
    }
  }

  /**
   * Incrementa el contador de premios ganados (registro de HOY).
   */
  public static function incrementarPremios($user_id, $cantidad = 1)
  {
    try {
      return \Drupal::database()->update(self::TABLE)
        ->expression('limit_wins', 'limit_wins + :c', [':c' => (int) $cantidad])
        ->fields(['updated_at' => date('Y-m-d H:i:s')])
        ->condition('user_id', (int) $user_id)
        ->condition('limit_date', self::hoy())
        ->execute();
    }
    catch (\Exception $e) {
      return FALSE;
    }
  }

  /**
   * Incrementa el contador de intentos fallidos (registro de HOY).
   */
  public static function incrementarIntentosFallidos($user_id, $cantidad = 1)
  {
    try {
      $config = \Drupal::config('michelob_corona_bot_config_general.settings');
      $max = (int) ($config->get('limit_failed_attempts') ?? 3);

      $data_hoy = self::obtener($user_id);

      // Si ya había alcanzado el límite hoy, validamos si su penalización expiró.
      // Si expiró, en lugar de incrementar a un valor mayor (por ej 4 o 5), le reiniciamos
      // y sumamos este nuevo fallo, otorgándole nuevas oportunidades (intentos frescos).
      if ($data_hoy && $data_hoy->failed_attempts >= $max) {
        $is_blocked = self::alcanzoLimiteIntentosFallidos($user_id);
        if (!$is_blocked) {
          return \Drupal::database()->update(self::TABLE)
            ->fields([
              'failed_attempts' => (int) $cantidad,
              'updated_at' => date('Y-m-d H:i:s'),
            ])
            ->condition('user_id', (int) $user_id)
            ->condition('limit_date', self::hoy())
            ->execute();
        }
      }

      // Comportamiento normal (sumar al de hoy)
      return \Drupal::database()->update(self::TABLE)
        ->expression('failed_attempts', 'failed_attempts + :c', [':c' => (int) $cantidad])
        ->fields(['updated_at' => date('Y-m-d H:i:s')])
        ->condition('user_id', (int) $user_id)
        ->condition('limit_date', self::hoy())
        ->execute();
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('UserLimits incrementarIntentosFallidos: @error', ['@error' => $e->getMessage()]);
      return FALSE;
    }
  }

  /**
   * Limpia el contador de intentos fallidos del registro de HOY (Al tener éxito).
   */
  public static function limpiarIntentosFallidos($user_id)
  {
    try {
      return \Drupal::database()->update(self::TABLE)
        ->fields([
          'failed_attempts' => 0,
          'updated_at' => date('Y-m-d H:i:s'),
        ])
        ->condition('user_id', (int) $user_id)
        ->condition('limit_date', self::hoy())
        ->execute();
    }
    catch (\Exception $e) {
      return FALSE;
    }
  }

  /**
   * Valida si el usuario alcanzó el límite de intentos fallidos.
   */
  public static function alcanzoLimiteIntentosFallidos($user_id)
  {
    $config = \Drupal::config('michelob_corona_bot_config_general.settings');
    $max = (int) ($config->get('limit_failed_attempts') ?? 3);
    $amount = (int) ($config->get('failed_attempts_block_amount') ?? 30);
    $unit = $config->get('failed_attempts_block_unit') ?? 'minutes';

    // Unidad al formato en inglés para DateTime/strtotime.
    $modifier = "+{$amount} {$unit}";

    try {
      // Obtener el registro más reciente sin importar la fecha, asumiendo que el límite superado bloquea.
      $data = \Drupal::database()->select(self::TABLE, 'l')
        ->fields('l')
        ->condition('user_id', (int) $user_id)
        ->condition('failed_attempts', $max, '>=')
        ->orderBy('updated_at', 'DESC')
        ->range(0, 1)
        ->execute()
        ->fetch();

      // Si no existe un registro con fallos superados o iguales al máximo, no está bloqueado.
      if (!$data) {
        return FALSE;
      }

      // Si alcanzó el límite, verificar si sigue dentro del periodo de bloqueo.
      $last_update = strtotime($data->updated_at);
      $blocked_until = strtotime($modifier, $last_update);
      $now = time();

      if ($now < $blocked_until) {
        // Sigue bloqueado.
        return TRUE;
      }

      // Ya expiró el bloqueo.
      return FALSE;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('UserLimits alcanzoLimiteIntentosFallidos: @error', ['@error' => $e->getMessage()]);
      return FALSE;
    }
  }

  /**
   * Valida si el usuario puede registrar más códigos HOY.
   */
  public static function puedeRegistrarCodigo($user_id)
  {
    $config = \Drupal::config('michelob_corona_bot_config_general.settings');
    $max = (int) ($config->get('limit_codes') ?? 5);
    $data = self::obtener($user_id);
    // Si no hay registro para hoy, puede registrar (aún no ha usado ninguno).
    if (!$data) {
      return TRUE;
    }
    return $data->limit_codes < $max;
  }

  /**
   * Valida si el usuario puede registrar más códigos en la campaña.
   */
  public static function puedeRegistrarCodigoCampana($user_id)
  {
    $config = \Drupal::config('michelob_corona_bot_config_general.settings');
    $max = (int) ($config->get('limit_codes_campana') ?? 50);

    $total = \Drupal::database()->select(CodeService::TABLE_REGISTRY, 'r')
      ->condition('user_id', (int) $user_id)
      ->countQuery()
      ->execute()
      ->fetchField();

    return (int) $total < $max;
  }

  /**
   * Valida si el usuario puede ganar más premios HOY.
   */
  public static function puedeGanar($user_id, $max = 1)
  {
    $data = self::obtener($user_id);
    // Si no hay registro para hoy, puede ganar.
    if (!$data) {
      return TRUE;
    }
    return $data->limit_wins < $max;
  }

  /**
   * Resetea los límites del usuario para HOY.
   */
  public static function resetear($user_id)
  {
    try {
      return \Drupal::database()->update(self::TABLE)
        ->fields([
          'limit_codes' => 0,
          'limit_wins' => 0,
          'failed_attempts' => 0,
          'updated_at' => date('Y-m-d H:i:s'),
        ])
        ->condition('user_id', (int) $user_id)
        ->condition('limit_date', self::hoy())
        ->execute();
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('UserLimits resetear: @error', ['@error' => $e->getMessage()]);
      return FALSE;
    }
  }

  /**
   * Elimina todos los registros de límites del usuario (admin).
   */
  public static function eliminar($user_id)
  {
    try {
      return \Drupal::database()->delete(self::TABLE)
        ->condition('user_id', (int) $user_id)
        ->execute();
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('UserLimits eliminar: @error', ['@error' => $e->getMessage()]);
      return FALSE;
    }
  }

}
