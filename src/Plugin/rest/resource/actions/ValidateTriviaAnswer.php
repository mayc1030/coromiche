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
 * Validate Trivia Answer.
 *
 * @RestResource(
 *   id = "validate_trivia_answer",
 *   label = @Translation("Validate Trivia Answer"),
 *   serialization_class = "",
 *   uri_paths = {
 *     "create" = "/api/corona-michelob/trivia/validate"
 *   }
 * )
 */
class ValidateTriviaAnswer extends ResourceBase {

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
   * Valida la respuesta de trivia de un usuario.
   */
  public function post($data) {
    $copy = \Drupal::config('michelob_corona_bot_endpoint_copy.settings');

    try {
      $request = \Drupal::request();
      $config = \Drupal::config('michelob_corona_bot_config_general.settings');
      $valid_api_key = $config->get('api_key');
      $provided_api_key = $request->headers->get('api-key') ?? $request->headers->get('x-api-key') ?? ($data['api_key'] ?? '');

      if (empty($valid_api_key) || $provided_api_key !== $valid_api_key) {
        return new ModifiedResourceResponse([
          'response' => 403,
          'message' => $copy->get('trivia_answer__api_key_invalid') ?: 'Acceso denegado. API key inválida.',
          'code_message' => $copy->get('trivia_answer__api_key_invalid__code_message') ?: 'API_KEY_INVALID',
        ], 403);
      }

      $phone = $data['phone'] ?? '';
      $question_id = $data['question_id'] ?? '';
      $answer_id = $data['answer_id'] ?? '';

      if (empty($phone) || empty($question_id) || empty($answer_id)) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('trivia_answer__missing_params') ?: 'Error: Faltan parámetros obligatorios (phone, question_id, answer_id).',
          'code_message' => $copy->get('trivia_answer__missing_params__code_message') ?: 'MISSING_PARAMS',
        ], 200);
      }

      $user = UserService::obtenerUsuario($phone);

      if (!$user) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('trivia_answer__user_not_found') ?: 'Error: Usuario no encontrado.',
          'code_message' => $copy->get('trivia_answer__user_not_found__code_message') ?: 'USER_NOT_FOUND',
        ], 200);
      }

      /** @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\TriviaService $triviaService */
      $triviaService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.trivia_service');
      $result = $triviaService->responderTrivia((int) $user->id, (int) $question_id, (int) $answer_id);

      $messages = [
        1 => $copy->get('trivia_answer__general_error') ?: 'Error general al validar la respuesta.',
        2 => $copy->get('trivia_answer__no_valid_attempt') ?: 'El usuario no tiene un intento válido en la trivia.',
        3 => $copy->get('trivia_answer__incorrect') ?: 'Respuesta incorrecta.',
        4 => $copy->get('trivia_answer__correct') ?: 'Respuesta correcta.',
      ];

      $code_messages = [
        1 => $copy->get('trivia_answer__general_error__code_message') ?: 'GENERAL_ERROR',
        2 => $copy->get('trivia_answer__no_valid_attempt__code_message') ?: 'NO_VALID_ATTEMPT',
        3 => $copy->get('trivia_answer__incorrect__code_message') ?: 'INCORRECT_ANSWER',
        4 => $copy->get('trivia_answer__correct__code_message') ?: 'CORRECT_ANSWER',
      ];

      $message = $messages[(int) $result] ?? ($copy->get('trivia_answer__unknown') ?: 'Estado desconocido.');
      $code_message = $code_messages[(int) $result] ?? ($copy->get('trivia_answer__unknown__code_message') ?: 'UNKNOWN_STATUS');

      return new ModifiedResourceResponse([
        'response' => (int) $result,
        'message' => $message,
        'code_message' => $code_message,
      ], 200);
    }
    catch (\Exception $e) {
      $this->logger->error('Error ValidateTriviaAnswer API: @error', ['@error' => $e->getMessage()]);
      return new ModifiedResourceResponse([
        'response' => 1,
        'message' => $copy->get('trivia_answer__exception') ?: 'Excepción no controlada en la validación de Trivia.',
        'code_message' => $copy->get('trivia_answer__exception__code_message') ?: 'EXCEPTION',
      ], 200);
    }
  }

}
