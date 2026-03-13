<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Service to handle the Grand Prize Challenge logic.
 */
class GrandPrizeChallengeService {

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The user participation service.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\UserParticipationService
   */
  protected $userParticipation;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The trivia service.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\TriviaService
   */
  protected $triviaService;

  /**
   * Constructor.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\UserParticipationService $userParticipation
   *   The user participation service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\TriviaService $triviaService
   *   The trivia service.
   */
  public function __construct(
    ConfigFactoryInterface $configFactory,
    UserParticipationService $userParticipation,
    EntityTypeManagerInterface $entityTypeManager,
    TriviaService $triviaService
  ) {
    $this->configFactory = $configFactory;
    $this->userParticipation = $userParticipation;
    $this->entityTypeManager = $entityTypeManager;
    $this->triviaService = $triviaService;
  }

  /**
   * Checks if a user is eligible for the Grand Prize Challenge.
   *
   * Compares the user's total participations (answered trivias) against
   * the configured participation threshold.
   *
   * @param int $userId
   *   The user ID.
   *
   * @return bool
   *   TRUE if the user meets or exceeds the threshold, FALSE otherwise.
   */
  public function isEligibleForGrandPrize($userId) {
    // Get the configured threshold.
    $config = $this->configFactory->get('michelob_corona_bot_config_general.settings');
    $threshold = $config->get('participation_threshold');

    // If threshold is not set or invalid, default to a high unattainable number or consider ineligible.
    if (!$threshold || $threshold <= 0) {
      return FALSE;
    }

    // Get user participations.
    $participationData = $this->userParticipation->getUserParticipations($userId);

    // UserParticipationService returns 1 if there's an error or no history.
    if (!is_array($participationData) || !isset($participationData['total_participaciones'])) {
      return FALSE;
    }

    $totalParticipations = (int) $participationData['total_participaciones'];

    return $totalParticipations >= $threshold;
  }

  /**
   * Obtiene el listado de leyendas configuradas.
   *
   * Retornos:
   * - Array vacío: Si no hay leyendas configuradas o están vacías.
   * - Array con leyendas: Listado de los nombres de nivel leyenda almacenados en configuración.
   *
   * @return array
   *   Array con estructura de nombres de leyenda.
   */
  public function getLeyendasDisponibles() {
    $config = $this->configFactory->get('michelob_corona_bot_config_general.settings');
    $leyendas = $config->get('leyendas_nombres');

    return is_array($leyendas) ? $leyendas : [];
  }

  /**
   * Obtiene 3 trivias aleatorias con categoría de reto_leyendas.
   *
   * Retornos:
   * - 1: Error / NO hay suficientes trivias de leyendas
   * - array: Array con las 3 trivias normalizadas.
   *
   * @return int|array
   *   1 en caso de error o falta de trivias, array con las trivias normalizadas en caso de éxito.
   */
  public function getRetoLeyendasTrivias() {
    try {
      $storage = $this->entityTypeManager->getStorage('node');

      // Obtener todos los IDs de trivias de la categoría reto_leyendas.
      $ids = $storage->getQuery()
        ->condition('type', 'trivia_entity')
        ->condition('field_categoria', 'reto_leyendas')
        ->accessCheck(FALSE)
        ->execute();

      if (empty($ids) || count($ids) < 3) {
        \Drupal::logger('michelob_corona_bot')->warning('No hay suficientes trivias de la categoría reto_leyendas para el Grand Prize Challenge.');
        // Error o insuficiencia de trivias.
        return 1;
      }

      // Seleccionar 3 claves aleatorias.
      $random_keys = array_rand($ids, 3);

      $selected_ids = [];
      foreach ($random_keys as $key) {
        $selected_ids[] = $ids[$key];
      }

      // Cargar los nodos de las 3 trivias.
      $trivias = $storage->loadMultiple($selected_ids);

      $trivias_normalizadas = [];
      foreach ($trivias as $trivia) {

        $data = [
          'id' => $trivia->id(),
          'title' => $trivia->get('field_trivia_title')->value,
          'questions' => [],
        ];

        foreach ($trivia->get('field_trivia_question_answer') as $q_ref) {
          $question = $q_ref->entity;
          if (!$question) {
            continue;
          }

          $q_data = [
            'id' => $question->id(),
            'text' => $question->get('field_trivia_question_text')->value,
            'answers' => [],
          ];

          foreach ($question->get('field_trivia_question_answer') as $a_ref) {
            $answer = $a_ref->entity;
            if (!$answer) {
              continue;
            }

            $q_data['answers'][] = [
              'id' => $answer->id(),
              'text' => $answer->get('field_trivia_answer_text')->value,
            ];
          }

          shuffle($q_data['answers']);
          $data['questions'][] = $q_data;
        }

        $trivias_normalizadas[] = $data;
      }

      return $trivias_normalizadas;

    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot')->error('Error en getRetoLeyendasTrivias: @e', [
        '@e' => $e->getMessage(),
      ]);
      return 1;
    }
  }

}
