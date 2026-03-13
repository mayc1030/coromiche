<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

use Drupal\Core\Database\Connection;

/**
 * Servicio para obtener las participaciones/premios de un usuario.
 */
class UserParticipationService {

  /**
   * Database connection service.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  /**
   * Constructor.
   *
   * @param \Drupal\Core\Database\Connection $database
   *   Database connection.
   */
  public function __construct(Connection $database)
  {
    $this->database = $database;
  }

  /**
   * Obtiene las participaciones (trivias respondidas) y códigos utilizados de un usuario.
   *
   * @param int $userId
   *   El ID del usuario.
   *
   * @return array|int
   *   Retorna un array con el total de participaciones y códigos utilizados,
   *   además del listado individual. Retorna 1 si hay error o no tiene historia.
   */
  public function getUserParticipations($userId) {
    try {
      if (empty($userId)) {
        return 1;
      }

      // Obtener todos los códigos registrados por el usuario.
      $queryCodes = $this->database->select('michelob_corona_bot_code_registry', 'cr');
      $queryCodes->condition('cr.user_id', (int) $userId);
      $queryCodes->fields('cr', ['code', 'created_at']);
      $queryCodes->orderBy('cr.created_at', 'DESC');

      $registries = $queryCodes->execute()->fetchAll();

      if (empty($registries)) {
        return 1;
      }

      $codigosUtilizados = [];
      foreach ($registries as $reg) {
        $codigosUtilizados[] = [
          'codigo' => trim($reg->code),
          'fecha_registro' => $reg->created_at,
        ];
      }

      // Obtener las trivias respondidas (participaciones efectivas)
      $queryTrivia = $this->database->select('michelob_corona_bot_code_registry', 'cr');
      $queryTrivia->join('michelob_corona_bot_trivia', 't', 'cr.id = t.code_registry_id');
      $queryTrivia->condition('cr.user_id', (int) $userId);
      $queryTrivia->fields('cr', ['code', 'trivia_answered_at']);
      $queryTrivia->fields('t', ['is_correct']);
      $queryTrivia->orderBy('cr.trivia_answered_at', 'DESC');

      $trivias = $queryTrivia->execute()->fetchAll();

      $participaciones = [];
      foreach ($trivias as $triv) {
        $participaciones[] = [
          'codigo' => trim($triv->code),
          'fecha_participacion' => $triv->trivia_answered_at,
          'es_correcta' => (bool) $triv->is_correct,
        ];
      }

      return [
        'total_codigos_utilizados' => count($codigosUtilizados),
        'codigos_utilizados' => $codigosUtilizados,
        'total_participaciones' => count($participaciones),
        'participaciones' => $participaciones,
      ];
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('Error al obtener participaciones del usuario @id: @error', [
          '@id' => $userId,
          '@error' => $e->getMessage(),
        ]);
      return 1;
    }
  }

}
