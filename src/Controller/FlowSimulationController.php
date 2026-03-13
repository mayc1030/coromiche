<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\UserService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\CodeService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\TriviaService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\PrizeSlotService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\PrizeService;
use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;

/**
 * Controlador para simular el flujo completo del bot.
 */
class FlowSimulationController extends ControllerBase {
  /**
   * {@inheritdoc}
   */
  protected $prizeSlotService;
  /**
   * {@inheritdoc}
   */
  protected $prizeService;
  /**
   * {@inheritdoc}
   */
  protected $triviaService;
  /**
   * {@inheritdoc}
   */
  protected $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container)
    {
    $instance = new static();
    $instance->prizeSlotService = $container->get('whatsapp_controller_functions_michelob_corona_bot.prize_slot');
    $instance->prizeService = $container->get('whatsapp_controller_functions_michelob_corona_bot.prize');
    $instance->triviaService = $container->get('whatsapp_controller_functions_michelob_corona_bot.trivia_service');
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function simulate(Request $request)
    {
    $createData = $request->query->get('create_data');
    $scenarioParam = $request->query->get('scenario') ?? 'win';

    if ($scenarioParam === 'all') {
      // Ejecución en Lote (Batch Report)
      $scenarios = ['win', 'points', 'returning_user', 'used_code', 'inactive_code', 'invalid_code'];
      $results = [];

      foreach ($scenarios as $scen) {
        if ($createData) {
          try {
            // 1. Crear datos únicos para este escenario
            $testData = $this->createTestData($scen);
            $phone = $testData['phone'];
            $code = $testData['code'];

            // 2. Ejecutar flujo
            $result = $this->processFlow($phone, $code, $scen);

            // 3. Enriquecer resultado con datos de setup
            array_unshift($result['trace'], [
                  'step' => '0. Setup',
                  'status' => 'OK',
                  'details' => "Datos creados para escenario: $scen",
                  'data' => $testData
              ]);

            $results[$scen] = $result;

          }
          catch (\Exception $e) {
            $results[$scen] = ['error' => $e->getMessage()];
          }
        }
        else {
          return new JsonResponse(['error' => 'Para scenario=all se requiere create_data=1'], 400);
        }
      }

      return new JsonResponse([
            'mode' => 'BATCH_EXECUTION',
            'summary' => 'Resultados de ejecución de todos los escenarios definidos.',
            'results' => $results
        ]);

    }
    else {
      // Ejecución Simple (Legacy / Single Scenario)
      $phone = $request->query->get('phone');
      $code = $request->query->get('code');
      $traceSetup = [];

      if ($createData) {
        try {
          $testData = $this->createTestData($scenarioParam);
          $phone = $testData['phone'];
          $code = $testData['code'];
          $traceSetup = [
                'step' => '0. Setup',
                'status' => 'OK',
                'details' => 'Datos de prueba creados',
                'data' => $testData
            ];
        }
        catch (\Exception $e) {
          return new JsonResponse(['error' => 'Error creando datos de prueba: ' . $e->getMessage()], 500);
        }
      }

      if (empty($phone) || empty($code)) {
        return new JsonResponse(['error' => 'Faltan parámetros phone y code'], 400);
      }

      $result = $this->processFlow($phone, $code, $scenarioParam);

      if (!empty($traceSetup)) {
        array_unshift($result['trace'], $traceSetup);
      }

      return new JsonResponse($result);
    }
  }

  /**
   * Ejecuta la lógica central del flujo para un usuario y código.
   */
  private function processFlow($phone, $code, $scenario)
    {
    $trace = [];

    // 1. Validar Usuario
    // ---------------------------------------------------------
    $userStatus = UserService::validateUserPhone($phone);
    $userStatusText = match ($userStatus) {
      1 => 'Error',
            2 => 'Usuario Registrado (Recurrente)',
            3 => 'Usuario No Registrado (Nuevo)',
            default => 'Desconocido'
    };

    $trace[] = [
          'step' => '1. Validar Usuario',
          'status' => $userStatus === 1 ? 'ERROR' : 'OK',
          'details' => $userStatusText,
          'input' => $phone,
          'result_code' => $userStatus
      ];

    if ($userStatus === 1) {
      return ['flow_simulation' => 'Fail', 'final_outcome' => 'STOP_AT_USER_VALIDATION', 'trace' => $trace];
    }

    // 2. Validar Código
    // ---------------------------------------------------------
    $codeStatus = CodeService::validarCodigo($code);
    $codeStatusText = match ($codeStatus) {
      1 => 'Error al validar',
            2 => 'Código Válido',
            3 => 'Código No Existe',
            4 => 'Código Ya Usado',
            5 => 'Código Inactivo (No activado)',
            default => 'Desconocido'
    };

    $trace[] = [
          'step' => '2. Validar Código',
          'status' => $codeStatus === 2 ? 'OK' : 'FAIL',
          'details' => $codeStatusText,
          'input' => $code,
          'result_code' => $codeStatus
      ];

    if ($codeStatus !== 2) {
      return ['flow_simulation' => 'Fail', 'final_outcome' => 'STOP_AT_CODE_VALIDATION', 'trace' => $trace];
    }

    // 3. Trivia
    // ---------------------------------------------------------
    $trivia = $this->triviaService->getRandomTrivia();
    if (empty($trivia)) {
      $trace[] = ['step' => '3. Trivia', 'status' => 'FAIL', 'details' => 'No hay trivias activas'];
      return ['flow_simulation' => 'Fail', 'final_outcome' => 'STOP_NO_TRIVIA', 'trace' => $trace];
    }

    $trace[] = [
          'step' => '3. Trivia Obtención',
          'status' => 'OK',
          'details' => 'Trivia seleccionada',
          'trivia_id' => $trivia['id']
      ];

    // 4. Determinación de Premio
    // ---------------------------------------------------------
    $now = new \DateTime('now', new \DateTimeZone('America/Santo_Domingo'));
    $activeSlots = $this->prizeSlotService->getActiveSlotsByDatetime($now);

    $wonPrize = NULL;
    $prizeName = 'NINGUNO';

    if (!empty($activeSlots)) {
      foreach ($activeSlots as $slot) {
        $prize = $this->prizeService->getPrizeById($slot->prize_id);
        if ($prize && $prize->active && $prize->stock_available > 0) {
          $wonPrize = $prize;
          $prizeName = $prize->name;
          break;
        }
      }
    }

    if ($wonPrize) {
      $trace[] = [
        'step' => '4. Determinación de Premio',
        'status' => 'WIN',
        'details' => '¡Coincide con Momento Ganador!',
        'prize' => $prizeName,
      ];
      $finalResult = 'WIN_PRIZE';
    }
    else {
      $trace[] = [
        'step' => '4. Determinación de Premio',
        'status' => 'CONSOLATION',
        'details' => 'No coincide con momento ganador.',
        'action' => 'Asignar 15 Puntos',
      ];
      $finalResult = 'WIN_POINTS';
    }

    return [
          'flow_simulation' => 'Success',
          'scenario' => $scenario,
          'final_outcome' => $finalResult,
          'trace' => $trace
      ];
  }

  /**
   * Crea datos de prueba para la simulación basado en escenarios.
   *
   * Scenarios:
   * - win (defecto): Usuario Nuevo, Codigo OK, Slot Activo.
   * - points: Usuario Nuevo, Codigo OK, Sin Slot (gana puntos).
   * - used_code: Usuario Nuevo, Codigo YA USADO.
   * - inactive_code: Usuario Nuevo, Codigo NO ACTIVADO.
   * - invalid_code: Usuario Nuevo, Codigo QUE NO EXISTE.
   * - returning_user: Usuario YA REGISTRADO, Codigo OK, Slot Activo.
   */
  protected function createTestData($scenario = 'win')
    {
    $suffix = rand(1000, 9999);
    $database = \Drupal::database();

    // 1. Usuario
    $phone = '555555' . $suffix;

    if ($scenario === 'returning_user') {
      $database->insert('whatsapp_controller_functions_michelob_corona_bot_user')
        ->fields([
          'phone' => $phone,
          'info_completa' => 1,
          'postal_code' => '00000',
          'birthdate' => '1990-01-01',
          'legales_1' => 1,
          'legales_2' => 1,
          'updated_at' => date('Y-m-d H:i:s'),
        ])
        ->execute();
    }

    // 2. Código
    $code = 'TEST-' . $suffix;

    if ($scenario === 'invalid_code') {
      $code = 'INVALID-' . $suffix;
    }
    else {
      $status = 0;
      $activated = 1;

      if ($scenario === 'used_code') {
        $status = 1;
      }
      if ($scenario === 'inactive_code') {
        $activated = 0;
      }

      $database->insert('michelob_corona_bot_code')
        ->fields([
          'code' => $code,
          'status' => $status,
          'activated' => $activated,
          'user_id' => 0,
          'created_at' => date('Y-m-d H:i:s'),
          'updated_at' => date('Y-m-d H:i:s'),
        ])
        ->execute();
    }

    // 3. Premio y Slot
    $prizeId = 0;

    if ($scenario === 'win' || $scenario === 'returning_user') {
      $prizeId = $this->prizeService->createPrize([
            'name' => 'Premio Test ' . $suffix,
            'stock' => 10,
            'active' => 1
        ]);

      $now = new \DateTime('now', new \DateTimeZone('America/Santo_Domingo'));
      $startObj = clone $now;
      $startObj->modify('-2 minutes');
      $endObj = clone $now;
      $endObj->modify('+20 minutes');

      $this->prizeSlotService->createSlot([
            'prize_id' => $prizeId,
            'recurrence_type' => 'specific_date',
            'specific_date' => $now->format('Y-m-d'),
            'start_time' => $startObj->format('H:i:s'),
            'end_time' => $endObj->format('H:i:s'),
            'active' => 1
        ]);
    }

    // 4. Crear Trivia (si no hay ninguna)
    try {
      $existingTrivia = $this->triviaService->getRandomTrivia();
      if (empty($existingTrivia)) {
        $this->createDummyTrivia();
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('sim')->error('Err trivia: ' . $e->getMessage());
    }

    return [
          'phone' => $phone,
          'code' => $code,
          'prize_id' => $prizeId,
          'scenario' => $scenario
      ];
  }

  /**
   * Crea una trivia de prueba con paragraphs.
   */
  protected function createDummyTrivia()
    {
    $ans1 = Paragraph::create([
      'type' => 'trivia_answer',
      'field_trivia_answer_text' => 'Respuesta Correcta',
      'field_trivia_answer_correct' => 1,
    ]);
    $ans1->save();

    $ans2 = Paragraph::create([
      'type' => 'trivia_answer',
      'field_trivia_answer_text' => 'Incorrecta',
      'field_trivia_answer_correct' => 0,
    ]);
    $ans2->save();

    $question1 = Paragraph::create([
      'type' => 'trivia_question',
      'field_trivia_question_text' => '¿Es esto una prueba?',
      'field_trivia_question_answer' => [$ans1, $ans2],
    ]);
    $question1->save();

    $node = Node::create([
      'type' => 'trivia_entity',
      'title' => 'Trivia de Prueba',
      'field_trivia_title' => 'Trivia Test',
      'field_trivia_question_answer' => [$question1],
      'status' => 1,
    ]);
    $node->save();
  }

}
