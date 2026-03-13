<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Plugin\rest\resource\actions;

use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\UserService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\AppRepository;
use Drupal\rest\ModifiedResourceResponse;
use Drupal\rest\Plugin\ResourceBase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Validate Trivia Answer and Get Prize immediately.
 *
 * @RestResource(
 *   id = "validate_trivia_and_get_prize",
 *   label = @Translation("Validate Trivia And Get Prize"),
 *   serialization_class = "",
 *   uri_paths = {
 *     "create" = "/api/corona-michelob/trivia/validate-and-prize"
 *   }
 * )
 */
class ValidateTriviaAndGetPrize extends ResourceBase {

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
   * Valida la respuesta de trivia y, si es correcta, obtiene el premio.
   */
  public function post($data) {
    $copy = \Drupal::config('michelob_corona_bot_endpoint_copy.settings');

    try {
      $request = \Drupal::request();
      $config = \Drupal::config('michelob_corona_bot_config_general.settings');
      $valid_api_key = $config->get('api_key');
      $provided_api_key = $request->headers->get('api-key') ?? $request->headers->get('x-api-key') ?? ($data['api_key'] ?? '');

      if (!empty($valid_api_key) && $provided_api_key !== $valid_api_key) {
        return new ModifiedResourceResponse([
          'response' => 403,
          'message' => $copy->get('trivia_and_prize__api_key_invalid') ?: 'Acceso denegado. API key inválida.',
          'code_message' => $copy->get('trivia_and_prize__api_key_invalid__code_message') ?: 'API_KEY_INVALID',
        ], 403);
      }

      $phone = $data['phone'] ?? '';
      $question_id = $data['question_id'] ?? '';
      $answer_id = $data['answer_id'] ?? '';

      if (empty($phone) || empty($question_id) || empty($answer_id)) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('trivia_and_prize__missing_params') ?: 'Error: Faltan parámetros obligatorios (phone, question_id, answer_id).',
          'code_message' => $copy->get('trivia_and_prize__missing_params__code_message') ?: 'MISSING_PARAMS',
        ], 200);
      }

      $user = UserService::obtenerUsuario($phone);

      if (!$user) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('trivia_and_prize__user_not_found') ?: 'Error: Usuario no encontrado.',
          'code_message' => $copy->get('trivia_and_prize__user_not_found__code_message') ?: 'USER_NOT_FOUND',
        ], 200);
      }

      /** @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\TriviaService $triviaService */
      $triviaService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.trivia_service');
      $result = $triviaService->responderTrivia((int) $user->id, (int) $question_id, (int) $answer_id);

      $messages = [
        1 => $copy->get('trivia_and_prize__general_error') ?: 'Error general al validar la respuesta.',
        2 => $copy->get('trivia_and_prize__no_valid_attempt') ?: 'El usuario no tiene un intento válido en la trivia.',
        3 => $copy->get('trivia_and_prize__incorrect') ?: 'Respuesta incorrecta.',
        4 => 'Respuesta correcta.',
      ];

      $code_messages = [
        1 => $copy->get('trivia_and_prize__general_error__code_message') ?: 'GENERAL_ERROR',
        2 => $copy->get('trivia_and_prize__no_valid_attempt__code_message') ?: 'NO_VALID_ATTEMPT',
        3 => $copy->get('trivia_and_prize__incorrect__code_message') ?: 'INCORRECT_ANSWER',
        4 => 'CORRECT_ANSWER',
      ];

      $message = $messages[(int) $result] ?? ($copy->get('trivia_and_prize__unknown') ?: 'Estado desconocido.');
      $code_message = $code_messages[(int) $result] ?? ($copy->get('trivia_and_prize__unknown__code_message') ?: 'UNKNOWN_STATUS');

      // Si la respuesta no es correcta (4), devolver el estado de la trivia de inmediato.
      if ((int) $result !== 4) {
        return new ModifiedResourceResponse([
          'response' => (int) $result,
          'message' => $message,
          'code_message' => $code_message,
        ], 200);
      }

      // Si la respuesta fue correcta, evaluamos el premio.
      /** @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\PrizeService $prizeService */
      $prizeService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.prize');
      $evaluation_result = $prizeService->evaluatePrizeForUsers($user->id);

      $prize_response_code = $evaluation_result['response'] ?? 1;

      // Unificamos la respuesta base asumiendo éxito en la trivia e información del premio.
      $final_response = [
      // Siempre será 4 si llegamos aquí.
        'trivia_response' => (int) $result,
        'trivia_message' => $message,
        'trivia_code_message' => $code_message,
        'prize_response' => $prize_response_code,
      ];

      if ($prize_response_code === 1) {
        $final_response['prize_message'] = $copy->get('trivia_and_prize__no_prize_eligible') ?: 'Error: No es posible asignar un premio debido a que el usuario no tiene trivia pendiente ganada o está incompleto.';
        $final_response['prize_code_message'] = $copy->get('trivia_and_prize__no_prize_eligible__code_message') ?: 'NO_PRIZE_ELIGIBLE';
      }
      elseif (in_array($prize_response_code, [2, 3])) {
        // Asignó premio o consolación.
        $final_response['prize_message'] = $copy->get('trivia_and_prize__success_prize') ?: 'Éxito';
        $final_response['prize_code_message'] = $copy->get('trivia_and_prize__success_prize__code_message') ?: 'PRIZE_ASSIGNED';

        if ($user->origin_record === 'api') {
          $final_response['type'] = $evaluation_result['type'] ?? ($evaluation_result['premio'][0]['type'] ?? '');
          $final_response['phone'] = $phone;

          $formatted_prizes = [];
          if (!empty($evaluation_result['premio'])) {
            foreach ($evaluation_result['premio'] as $p) {
              $formatted_prizes[] = [
                'prize_id' => $p['prize_id'] ?? NULL,
                'name' => $p['name'],
                'type' => $p['type'] ?? '',
                'category' => $p['category'] ?? '',
              ];
            }
          }
          $final_response['prize'] = $formatted_prizes;
        }
        else {
          $final_response['phone'] = $phone;
          $final_response['prize'] = $evaluation_result['premio'] ?? [];
        }
      }
      else {
        // Result 4 from prize: no ganó premio / suerte a la próxima.
        $final_response['prize_message'] = $copy->get('trivia_and_prize__no_prize_won') ?: 'El usuario no obtuvo ningún premio en esta ocasión.';
        $final_response['prize_code_message'] = $copy->get('trivia_and_prize__no_prize_won__code_message') ?: 'NO_PRIZE_WON';
        $final_response['phone'] = $phone;
        $final_response['prize'] = [];
      }

      // Para un uso óptimo del frontend, enviamos 'response' como un código principal (2 o 3 para éxito, 4 para no ganó, etc.)
      // De esta forma los clientes pueden leer un campo 'response' en la raíz similar al endpoint anterior.
      $final_response['response'] = $prize_response_code;

      return new ModifiedResourceResponse($final_response, 200);

    }
    catch (\Exception $e) {
      $this->logger->error('Error ValidateTriviaAndGetPrize API: @error', ['@error' => $e->getMessage()]);
      return new ModifiedResourceResponse([
      // Error.
        'response' => 1,
        'message' => $copy->get('trivia_and_prize__exception') ?: 'Excepción no controlada en validación de trivia y asignación de premio.',
        'code_message' => $copy->get('trivia_and_prize__exception__code_message') ?: 'EXCEPTION',
        'trivia_response' => 1,
        'prize_response' => 1,
      ], 500);
    }
  }

}
