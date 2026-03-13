<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

/**
 * Servicio para gestión y validación de códigos.
 */
class CodeService {

  const TABLE = 'michelob_corona_bot_code';
  const TABLE_REGISTRY = 'michelob_corona_bot_code_registry';

  /**
   * Obtiene un código por su valor.
   */
  public static function obtenerPorCodigo($code)
  {
    try {
      if (empty($code)) {
        return NULL;
      }

      return \Drupal::database()->select(self::TABLE, 'c')
        ->fields('c')
        ->condition('code', trim($code))
        ->execute()
        ->fetch();
    }
    catch (\Exception $e) {
      return NULL;
    }
  }

  /**
   * Valida el estado de un código.
   *
   * Retornos (para el bot):
   * - 1: Error
   * - 2: Código válido (activo y no usado)
   * - 3: Código no existe
   * - 4: Código ya usado
   * - 5: Código no activado.
   */
  public static function validarCodigo($code)
  {
    try {
      $data = self::obtenerPorCodigo($code);

      if (!$data) {
        return 3;
      }

      if ((int) $data->activated !== 1) {
        return 5;
      }

      if ((int) $data->status === 1) {
        return 4;
      }

      return 2;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('validarCodigo: @error', ['@error' => $e->getMessage()]);
      return 1;
    }
  }

  /**
   * Marca un código como usado y lo asigna a un usuario.
   *
   * Retornos:
   * - 1: Error
   * - 2: Éxito (Marcado como usado)
   * - 3: Código no existe
   * - 4: Código ya usado
   * - 5: Código no activado.
   */
  public static function usarCodigo($code, $user_id)
  {
    try {
      // Validamos estado actual antes de intentar usar (segun tu edicion sin comentarios)
      $estado = self::validarCodigo($code);

      // Si el código no es valido (2), retornamos el estado de error correspondiente.
      if ($estado !== 2) {
        return $estado;
      }

      $updated = \Drupal::database()->update(self::TABLE)
        ->fields([
          'status' => 1,
          'updated_at' => date('Y-m-d H:i:s'),
        ])
        ->condition('code', trim($code))
        ->execute();

      return $updated ? 2 : 1;

    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('usarCodigo: @error', ['@error' => $e->getMessage()]);
      return 1;
    }
  }

  /**
   * Activa o desactiva un código.
   *
   * Retornos:
   * - 1: Error
   * - 2: Éxito
   * - 3: Código no existe.
   */
  public static function cambiarEstadoActivado($code, $activo = TRUE)
  {
    try {
      $existe = self::obtenerPorCodigo($code);
      if (!$existe) {
        return 3;
      }

      $updated = \Drupal::database()->update(self::TABLE)
        ->fields([
          'activated' => $activo ? 1 : 0,
          'updated_at' => date('Y-m-d H:i:s'),
        ])
        ->condition('code', trim($code))
        ->execute();

      // Asumimos éxito si no lanza excepción.
      return 2;
    }
    catch (\Exception $e) {
      return 1;
    }
  }

  /**
   * Crea un código nuevo.
   *
   * Retornos:
   * - 1: Error
   * - 2: Éxito
   * - 3: Código ya existe (Duplicate)
   */
  public static function crear($code, $activated = 1)
  {
    try {
      $existe = self::obtenerPorCodigo($code);
      if ($existe) {
        // Modificado por usuario a 3.
        return 3;
      }

      $inserted = \Drupal::database()->insert(self::TABLE)
        ->fields([
          'code' => trim($code),
          'status' => 0,
          'activated' => (int) $activated,
          'created_at' => date('Y-m-d H:i:s'),
          'updated_at' => date('Y-m-d H:i:s'),
        ])
        ->execute();

      return $inserted ? 2 : 1;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('crear código: @error', ['@error' => $e->getMessage()]);
      return 1;
    }
  }

  /**
   * Lista códigos (opcional por estado).
   */
  public static function listar($status = NULL)
  {
    $query = \Drupal::database()->select(self::TABLE, 'c')
      ->fields('c')
      ->orderBy('created_at', 'DESC');

    if ($status !== NULL) {
      $query->condition('status', (int) $status);
    }

    return $query->execute()->fetchAll();
  }

  /**
   * Registra un código para un usuario (función unificada).
   *
   * Retornos (para el bot):
   * - 1: Error general
   * - 2: Alcanzó el límite de códigos (no puede registrar más)
   * - 3: Alcanzó el límite de intentos de códigos erróneos
   * - 4: Código ya fue registrado/usado
   * - 5: Código no existe (registrado como intento fallido)
   * - 6: Código registrado exitosamente.
   * - 7: Usuario está bloqueado.
   */
  public static function registrarCodigo($code, $user_id)
  {
    try {
      if (empty($code) || empty($user_id)) {
        // Loggear error específico sobre datos faltantes.
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
          ->error('registrarCodigo: Código o user_id vacío. Código: @code, User ID: @user_id',
             ['@code' => $code, '@user_id' => $user_id]);
        return 1;
      }

      // 0. Verificar si el usuario está bloqueado.
      $user = \Drupal::database()->select('whatsapp_controller_functions_michelob_corona_bot_user', 'u')
        ->fields('u', ['is_blocked'])
        ->condition('id', $user_id)
        ->execute()
        ->fetchObject();

      if ($user && !empty($user->is_blocked)) {
        // Código 7: Usuario está bloqueado.
        return 7;
      }

      // 1. Verificar/crear registro de límites del usuario.
      $existeLimites = UserLimitsService::existe($user_id);
      if ($existeLimites === 1) {
        // Loggear error específico sobre fallo al verificar límites del usuario.
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('registrarCodigo: Error al verificar límites del usuario. Usuario: @user_id', ['@user_id' => $user_id]);
        return 1;
      }
      if ($existeLimites === 3) {
        UserLimitsService::crear($user_id);
      }

      // 2. Verificar límite de intentos fallidos.
      if (UserLimitsService::alcanzoLimiteIntentosFallidos($user_id)) {
        return 3;
      }

      // 3. Verificar límite de códigos del usuario.
      if (!UserLimitsService::puedeRegistrarCodigo($user_id)) {
        return 2;
      }

      // 4. Validar el código.
      $estadoCodigo = self::validarCodigo($code);

      switch ($estadoCodigo) {
        case 1:
          // Loggear error específico.
          \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
            ->error('registrarCodigo: Error al validar código. Código: @code, Resultado validarCodigo: @estado',
               ['@code' => $code, '@estado' => $estadoCodigo]);
          return 1;

        case 3:
          // Código no existe → intento fallido.
          UserLimitsService::incrementarIntentosFallidos($user_id);
          return 5;

        case 4:
          // Código ya usado.
          UserLimitsService::incrementarIntentosFallidos($user_id);
          return 4;

        case 5:
          // Código no activado → intento fallido.
          UserLimitsService::incrementarIntentosFallidos($user_id);
          return 5;

        case 2:
          // Código válido → proceder a registrar.
          break;

        default:
          // Loggear estado inesperado.
          \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
            ->error('registrarCodigo: Estado de código inesperado. Código: @code, Estado: @estado',
             ['@code' => $code, '@estado' => $estadoCodigo]);
          return 1;
      }

      // 5. Marcar código como usado.
      $resultadoUsar = self::usarCodigo($code, $user_id);
      if ($resultadoUsar !== 2) {
        // Loggear error inesperado: código validado pero no pudo ser marcado como usado.
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
          ->error('registrarCodigo: Código validado pero no pudo ser marcado como usado. Código: @code, Resultado usarCodigo: @resultado',
            ['@code' => $code, '@resultado' => $resultadoUsar]);
        return 1;
      }

      // 6. Obtener datos del código para la registry.
      $dataCodigo = self::obtenerPorCodigo($code);
      if (!$dataCodigo) {
        // Loggear error inesperado: código no encontrado después de validación exitosa.
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('registrarCodigo: Código no encontrado después de validación exitosa. Código: @code', ['@code' => $code]);
        return 1;
      }

      // 7. Insertar registro en code_registry.
      \Drupal::database()->insert(self::TABLE_REGISTRY)
        ->fields([
          'code_id' => (int) $dataCodigo->id,
          'code' => trim($code),
          'user_id' => (int) $user_id,
          'trivia_status' => 0,
          'created_at' => date('Y-m-d H:i:s'),
        ])
        ->execute();

      // 8. Incrementar contador de códigos usados.
      UserLimitsService::incrementarCodigos($user_id);

      // Limpiar los intentos fallidos al ingresar un código correcto.
      UserLimitsService::limpiarIntentosFallidos($user_id);

      // 9. Éxito.
      return 6;

    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('registrarCodigo: @error', ['@error' => $e->getMessage()]);
      return 1;
    }
  }

}
