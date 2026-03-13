<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Plugin\rest\resource\actions;

use Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\UserService;
use Drupal\whatsapp_controller_functions_michelob_corona_bot\AppRepository;
use Drupal\rest\ModifiedResourceResponse;
use Drupal\rest\Plugin\ResourceBase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Get Triva.
 *
 * @RestResource(
 *   id = "get_trivia",
 *   label = @Translation("Get Trivia"),
 *   serialization_class = "",
 *   uri_paths = {
 *     "canonical" = "/api/corona-michelob/trivia"
 *   }
 * )
 */
class GetTrivia extends ResourceBase {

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
    parent::__construct(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $serializer_formats,
      $logger
    );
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
   * Obtiene la trivia pendiente de un usuario.
   */
  public function get(Request $request) {
    $copy = \Drupal::config('michelob_corona_bot_endpoint_copy.settings');

    try {
      $config = \Drupal::config('michelob_corona_bot_config_general.settings');
      $valid_api_key = $config->get('api_key');
      $provided_api_key = $request->headers->get('api-key') ?? $request->headers->get('x-api-key') ?? $request->query->get('api_key');

      if (empty($valid_api_key) || $provided_api_key !== $valid_api_key) {
        return new ModifiedResourceResponse([
          'response' => 403,
          'message' => $copy->get('get_trivia__api_key_invalid') ?: 'Acceso denegado. API key inválida.',
          'code_message' => $copy->get('get_trivia__api_key_invalid__code_message') ?: 'API_KEY_INVALID',
          'trivia' => [],
        ], 403);
      }

      $phone = $request->query->get('phone');
      $code = $request->query->get('code');

      if (empty($phone)) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('get_trivia__missing_phone') ?: 'Error: Missing phone parameter.',
          'code_message' => $copy->get('get_trivia__missing_phone__code_message') ?: 'MISSING_PHONE',
          'trivia' => [],
        ], 200);
      }

      if (empty($code)) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('get_trivia__missing_code') ?: 'Error: Missing code parameter.',
          'code_message' => $copy->get('get_trivia__missing_code__code_message') ?: 'MISSING_CODE',
          'trivia' => [],
        ], 400);
      }

      $user = UserService::obtenerUsuario($phone);

      if (!$user) {
        return new ModifiedResourceResponse([
          'response' => 1,
          'message' => $copy->get('get_trivia__user_not_found') ?: 'Error: Usuario no encontrado.',
          'code_message' => $copy->get('get_trivia__user_not_found__code_message') ?: 'USER_NOT_FOUND',
          'trivia' => [],
        ], 200);
      }

      /** @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\TriviaService $triviaService */
      $triviaService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.trivia_service');
      $result = $triviaService->obtenerTriviaParaUsuario($user->id, $code);

      // Si el servicio devuelve Array, se encontró y asignó la trivia exitosamente.
      if (is_array($result)) {
        // Adaptar estructura si viene de API.
        if ($user->origin_record === 'api') {
          $trivia_formatted = [
            'questions' => $result['questions'] ?? []
          ];
        }
        else {
          $trivia_formatted = $result;
        }

        return new ModifiedResourceResponse([
          'response' => 3,
          'message' => $copy->get('get_trivia__success') ?: 'Éxito: Trivia asignada correctamente.',
          'code_message' => $copy->get('get_trivia__success__code_message') ?: 'TRIVIA_ASSIGNED',
          'trivia' => [$trivia_formatted],
        ], 200);
      }

      // 1 = Error general
      // 2 = El usuario ya respondió la trivia / no tiene trivias pendientes
      if ((int) $result === 2) {
        $message = $copy->get('get_trivia__no_pending') ?: 'Aviso: No hay trivia pendiente o el usuario ya la respondió.';
        $code_msg = $copy->get('get_trivia__no_pending__code_message') ?: 'NO_PENDING_TRIVIA';
      }
      else {
        $message = $copy->get('get_trivia__general_error') ?: 'Error general al intentar obtener la trivia.';
        $code_msg = $copy->get('get_trivia__general_error__code_message') ?: 'GENERAL_ERROR';
      }

      return new ModifiedResourceResponse([
        'response' => (int) $result,
        'message' => $message,
        'code_message' => $code_msg,
        'trivia' => [],
      ], 200);
    }
    catch (\Exception $e) {
      $this->logger->error('Error GetTrivia API: @error', ['@error' => $e->getMessage()]);
      return new ModifiedResourceResponse([
        'response' => 1,
        'message' => $copy->get('get_trivia__exception') ?: 'Excepción no controlada en el servicio de Trivia.',
        'code_message' => $copy->get('get_trivia__exception__code_message') ?: 'EXCEPTION',
        'trivia' => [],
      ], 200);
    }
  }

}
