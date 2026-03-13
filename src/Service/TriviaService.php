<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Database\Connection;

/**
 * Servicio para manejo de Trivias del bot.
 */
class TriviaService {

  /**
   * Gestor de entidades.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * Conexión a base de datos.
   */
  protected Connection $database;

  public function __construct(
    EntityTypeManagerInterface $entityTypeManager,
    Connection $database
  ) {
    $this->entityTypeManager = $entityTypeManager;
    $this->database = $database;
  }

  /**
   * Obtiene una trivia aleatoria.
   *
   * Retornos:
   * - array: Trivia normalizada
   * - []: No hay trivias.
   */
  public function getRandomTrivia(): array
  {
    $storage = $this->entityTypeManager->getStorage('node');

    $ids = $storage->getQuery()
      ->condition('type', 'trivia_entity')
      ->condition('field_categoria', 'general')
      ->accessCheck(FALSE)
      ->execute();

    if (empty($ids)) {
      return [];
    }

    $trivia = $storage->load($ids[array_rand($ids)]);

    return $this->normalizeTrivia($trivia);
  }

  /**
   * Valida una respuesta.
   *
   * Retornos:
   * - 1: Error
   * - 2: Correcta
   * - 3: Incorrecta.
   */
  public function validateAnswer(int $answer_id): int
  {
    $answer = $this->entityTypeManager
      ->getStorage('paragraph')
      ->load($answer_id);

    if (!$answer) {
      return 1;
    }

    return ((int) $answer->get('field_trivia_answer_correct')->value === 1)
      ? 2
      : 3;
  }

  /**
   * Guarda la respuesta del usuario.
   *
   * Retornos:
   * - 1: Error
   * - 2: Guardado correctamente.
   */
  public function saveUserAnswer(
    int $user_id,
    int $trivia_id,
    int $question_id,
    int $answer_id,
    int $is_correct
  ): int {
    try {
      $this->database->insert('michelob_corona_bot_trivia')
        ->fields([
          'user_id' => $user_id,
          'trivia_id' => $trivia_id,
          'question_id' => $question_id,
          'answer_id' => $answer_id,
          'is_correct' => $is_correct,
        ])
        ->execute();

      return 2;
    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot')->error('saveUserAnswer: @e', [
        '@e' => $e->getMessage(),
      ]);
      return 1;
    }
  }

  /**
   * Verifica si el usuario ya respondió una trivia.
   *
   * Retornos:
   * - 1: Error
   * - 2: Ya respondió
   * - 3: No ha respondido.
   */
  public function userAnsweredTrivia(int $user_id, int $trivia_id): int
  {
    try {
      $exists = $this->database->select('michelob_corona_bot_trivia', 't')
        ->fields('t', ['id'])
        ->condition('user_id', $user_id)
        ->condition('trivia_id', $trivia_id)
        ->range(0, 1)
        ->execute()
        ->fetchField();

      return $exists ? 2 : 3;
    }
    catch (\Exception $e) {
      return 1;
    }
  }

  /**
   * Normaliza la trivia para API / WhatsApp.
   */
  protected function normalizeTrivia($trivia): array
  {
    $data = [
      'id' => $trivia->id(),
      'title' => $trivia->get('field_trivia_title')->value,
      'questions' => [],
    ];

    foreach ($trivia->get('field_trivia_question_answer') as $q_ref) {
      $question = $q_ref->entity;

      $q = [
        'id' => $question->id(),
        'text' => $question->get('field_trivia_question_text')->value,
        'answers' => [],
      ];

      foreach ($question->get('field_trivia_question_answer') as $a_ref) {
        $answer = $a_ref->entity;

        $q['answers'][] = [
          'id' => $answer->id(),
          'text' => $answer->get('field_trivia_answer_text')->value,
        ];
      }

      shuffle($q['answers']);
      $data['questions'][] = $q;
    }

    return $data;
  }

  /**
   * Obtiene trivia para el usuario basándose en su id y el código ingresado.
   *
   * Verifica si el usuario tiene un código usado con trivia_status = 0
   * en la tabla michelob_corona_bot_code_registry para ese código en específico.
   * Si lo tiene, asigna una trivia.
   *
   * Retornos (para el bot):
   * - 1: Error general
   * - 2: El usuario ya respondio la trivia
   * - 3: Pregunta asignada (retorna objeto de trivia)
   *
   * @param int $user_id
   *   ID del usuario.
   * @param string $code
   *   El código ingresado por el usuario.
   *
   * @return int|array
   *   1 o 2 si no hay trivia, o array con la trivia normalizada si retorno 3.
   */
  public function obtenerTriviaParaUsuario(int $user_id, string $code = '')
  {
    try {
      if (empty($user_id)) {
        // Loggear error específico sobre user_id faltante.
        \Drupal::logger('michelob_corona_bot')->error('obtenerTriviaParaUsuario: user_id vacío. User ID: @user_id', ['@user_id' => $user_id]);
        return 1;
      }

      // 1. Buscar el último registro de código con trivia pendiente.
      $query = $this->database
        ->select('michelob_corona_bot_code_registry', 'cr')
        ->fields('cr')
        ->condition('user_id', $user_id)
        ->condition('trivia_status', 0);

      if (!empty($code)) {
        $query->condition('code', trim($code));
      }

      $codigoPendiente = $query->orderBy('created_at', 'DESC')
        ->range(0, 1)
        ->execute()
        ->fetch();

      if (!$codigoPendiente) {
        return 2;
      }

      // 2. Obtener trivia aleatoria.
      $trivia = $this->getRandomTrivia();

      if (empty($trivia)) {
        // Loggear error específico sobre falta de trivias disponibles.
        \Drupal::logger('michelob_corona_bot')->error('obtenerTriviaParaUsuario: No hay trivias disponibles para asignar al usuario @uid.', ['@uid' => $user_id]);
        return 1;
      }

      // 3. Marcar trivia_status = 1, guardar fecha y JSON de la trivia asignada.
      $this->database->update('michelob_corona_bot_code_registry')
        ->fields([
          'trivia_status' => 1,
          'trivia_assigned_at' => date('Y-m-d H:i:s'),
          'trivia_json' => json_encode($trivia, JSON_UNESCAPED_UNICODE),
        ])
        ->condition('id', $codigoPendiente->id)
        ->execute();

      // 4. Retornar objeto de trivia.
      return $trivia;

    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot')->error('obtenerTriviaParaUsuario: @e', [
        '@e' => $e->getMessage(),
      ]);
      return 1;
    }
  }

  /**
   * Trivia user.
   */
  public static function triviaUser(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
  ) {
    // user_id from variables.
    $user_id = $variables['users_field_data']['user_id'];

    $triviaService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.trivia_service');
    $trivia = $triviaService->obtenerTriviaParaUsuario($user_id);
    if (is_array($trivia)) {
      // Save trivia in variables for later use in response.
      $variables['trivia']['question_id'] = $trivia['questions'][0]['id'] ?? '';
      $variables['trivia']['question_title'] = $trivia['questions'][0]['text'] ?? '';
      $variables['trivia']['op_1'] = $trivia['questions'][0]['answers'][0]['text'] ?? '';
      $variables['trivia']['op_1_id'] = $trivia['questions'][0]['answers'][0]['id'] ?? '';
      $variables['trivia']['op_2'] = $trivia['questions'][0]['answers'][1]['text'] ?? '';
      $variables['trivia']['op_2_id'] = $trivia['questions'][0]['answers'][1]['id'] ?? '';
      $variables['trivia']['op_3'] = $trivia['questions'][0]['answers'][2]['text'] ?? '';
      $variables['trivia']['op_3_id'] = $trivia['questions'][0]['answers'][2]['id'] ?? '';
      // Save config user_id.
      $keyStoredData = "WP_Phone_$fromPhone";
      $configRelevantData = $typebot === 'main'
        ? 'whatsapp_cloud_api_150.storingRelevantData'
        : 'whatsapp_cloud_api_150.storingRelevantData_' . $typebot . '_' . $fromPhone;
      $storingEditableConfig = \Drupal::configFactory()->getEditable($configRelevantData);
      $storingEditableConfig->set($keyStoredData, $variables)->save();
      return 3;
    }
    return $trivia;

  }

  /**
   * Responde la trivia del usuario.
   *
   * Valida que el usuario tenga un código con trivia asignada (trivia_status=1),
   * valida la respuesta, guarda en BD y registra la fecha de respuesta.
   *
   * Retornos (para el bot):
   * - 1: Error general
   * - 2: El usuario no tiene intento válido en la trivia
   * - 3: Respuesta incorrecta
   * - 4: Respuesta correcta
   */
  public function responderTrivia(int $user_id, int $question_id, int $answer_id): int
  {
    try {
      if (empty($user_id) || empty($question_id) || empty($answer_id)) {
        return 1;
      }

      // 1. Verificar que el usuario tiene un registro con trivia asignada (trivia_status = 1).
      $registroConTrivia = $this->database
        ->select('michelob_corona_bot_code_registry', 'cr')
        ->fields('cr')
        ->condition('user_id', $user_id)
        ->condition('trivia_status', 1)
        ->orderBy('created_at', 'DESC')
        ->range(0, 1)
        ->execute()
        ->fetch();

      if (!$registroConTrivia) {
        // Log error: El usuario no tiene un intento válido en la trivia.
        \Drupal::logger('michelob_corona_bot')->error('responderTrivia: El usuario @uid no tiene un intento válido en la trivia.', [
          '@uid' => $user_id,
        ]);
        return 2;
      }

      // 2. Validar la respuesta.
      $resultado = $this->validateAnswer($answer_id);
      if ($resultado === 1) {
        return 1;
      }

      $esCorrecta = ($resultado === 2) ? 1 : 0;

      // 3. Obtener trivia_id real desde el JSON guardado en code_registry.
      $triviaId = 0;
      if (!empty($registroConTrivia->trivia_json)) {
        $triviaData = json_decode($registroConTrivia->trivia_json, TRUE);
        $triviaId = (int) ($triviaData['id'] ?? 0);
      }

      // 4. Guardar la respuesta en michelob_corona_bot_trivia.
      $this->database->insert('michelob_corona_bot_trivia')
        ->fields([
          'user_id' => $user_id,
          'trivia_id' => $triviaId,
          'question_id' => $question_id,
          'answer_id' => $answer_id,
          'is_correct' => $esCorrecta,
          'code_registry_id' => (int) $registroConTrivia->id,
        ])
        ->execute();

      // 5. Guardar fecha de respuesta en el registro.
      $this->database->update('michelob_corona_bot_code_registry')
        ->fields([
          'trivia_status' => 2,
          'trivia_answered_at' => date('Y-m-d H:i:s'),
        ])
        ->condition('id', $registroConTrivia->id)
        ->execute();

      // 6. Validar si es la primera tapa registrada.
      $firstTapa = $this->database->select('michelob_corona_bot_code_registry', 'cr')
        ->fields('cr', ['id'])
        ->condition('user_id', $user_id)
        ->execute()
        ->fetchAll();

      if (count($firstTapa) === 1) {
        return 4;
      }

      // 7. Retornar resultado.
      return $esCorrecta ? 4 : 3;

    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot')->error('responderTrivia: @e', [
        '@e' => $e->getMessage(),
      ]);
      return 1;
    }
  }

  /**
   * Trivia user.
   */
  public static function responseTriviaForUser($variables, $fromPhone = NULL, $typebot = NULL) {
    // user_id from variables.
    $user_id = $variables['users_field_data']['user_id'];
    $question_id = $variables['trivia']['question_id'];
    $question_response = $variables['users_field_data']['question_trivia_response'];

    if (empty($user_id) || empty($question_id) || empty($question_response)) {
      return 1;
    }

    $triviaService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.trivia_service');
    $response = $triviaService->responderTrivia($user_id, $question_id, $question_response);

    return $response;
  }

}
