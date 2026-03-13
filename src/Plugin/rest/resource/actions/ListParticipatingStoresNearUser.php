<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Plugin\rest\resource\actions;

use Drupal\whatsapp_controller_functions_michelob_corona_bot\AppRepository;
use Drupal\rest\ModifiedResourceResponse;
use Drupal\rest\Plugin\ResourceBase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * List Participating Stores Near User.
 *
 * @RestResource(
 *   id = "list_participating_stores_near_user",
 *   label = @Translation("List Participating Stores Near User"),
 *   serialization_class = "",
 *   uri_paths = {
 *     "canonical" = "/api/corona-michelob/stores"
 *   }
 * )
 */
class ListParticipatingStoresNearUser extends ResourceBase {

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
   * Obtiene una lista de tiendas participantes cercanas a una ubicación.
   */
  public function get(Request $request)
  {
    $copy = \Drupal::config('michelob_corona_bot_endpoint_copy.settings');

    try {
      $lat = $request->query->get('lat');
      $lng = $request->query->get('lng');
      $address = $request->query->get('address');
      $radius_km = $request->query->get('radius_km', 5);
      $channel = $request->query->get('channel');

      // Validar API Key.
      $config = \Drupal::config('michelob_corona_bot_config_general.settings');
      $valid_api_key = $config->get('api_key');
      $provided_api_key = $request->headers->get('api-key') ?? $request->headers->get('x-api-key') ?? $request->query->get('api_key');

      if (!empty($valid_api_key) && $provided_api_key !== $valid_api_key) {
        return new ModifiedResourceResponse([
          'error' => 'Forbidden',
          'message' => $copy->get('stores__api_key_invalid') ?: 'Acceso denegado. API key inválida.',
          'code_message' => $copy->get('stores__api_key_invalid__code_message') ?: 'API_KEY_INVALID',
        ], 403);
      }

      if (empty($lat) || empty($lng)) {
        if (empty($address)) {
          return new ModifiedResourceResponse([
            'error' => 'Bad Request',
            'message' => $copy->get('stores__missing_location') ?: 'Either lat/lng or address must be provided.',
            'code_message' => $copy->get('stores__missing_location__code_message') ?: 'MISSING_LOCATION',
          ], 400);
        }

        // Use Google Maps Geocoding API if address is provided.
        $google_api_key = \Drupal::config('michelob_corona_bot_config_general.settings')->get('google_maps_api_key');
        if (empty($google_api_key)) {
          return new ModifiedResourceResponse([
            'error' => 'Configuration Error',
            'message' => $copy->get('stores__maps_key_missing') ?: 'Google Maps API key is not configured.',
            'code_message' => $copy->get('stores__maps_key_missing__code_message') ?: 'MAPS_KEY_MISSING',
          ], 500);
        }

        $url = 'https://maps.googleapis.com/maps/api/geocode/json?address=' . urlencode($address) . '&key=' . $google_api_key;

        try {
          $client = \Drupal::httpClient();
          $response = $client->request('GET', $url);
          $data = json_decode($response->getBody(), TRUE);

          if (!empty($data['results'][0]['geometry']['location'])) {
            $lat = $data['results'][0]['geometry']['location']['lat'];
            $lng = $data['results'][0]['geometry']['location']['lng'];
          }
          else {
            return new ModifiedResourceResponse([
              'error' => 'Not Found',
              'message' => $copy->get('stores__geocode_failed') ?: 'Could not geocode the provided address.',
              'code_message' => $copy->get('stores__geocode_failed__code_message') ?: 'GEOCODE_FAILED',
            ], 404);
          }
        }
        catch (\Exception $e) {
          $this->logger->error('Geocoding error: ' . $e->getMessage());
          return new ModifiedResourceResponse([
            'error' => 'Geocoding Error',
            'message' => $copy->get('stores__geocode_error') ?: 'Failed to connect to geocoding service.',
            'code_message' => $copy->get('stores__geocode_error__code_message') ?: 'GEOCODE_ERROR',
          ], 500);
        }
      }

      $stores = $this->repository->getStoresNear($lat, $lng, $radius_km, $channel);

      return new ModifiedResourceResponse([
        'stores' => $stores
      ], 200);

    }
    catch (\Exception $e) {
      $this->logger->error('Error in ListParticipatingStoresNearUser: ' . $e->getMessage());
      return new ModifiedResourceResponse([
        'error' => 'Internal Server Error',
        'message' => $copy->get('stores__exception') ?: 'An unexpected error occurred.',
        'code_message' => $copy->get('stores__exception__code_message') ?: 'EXCEPTION',
      ], 500);
    }
  }

}
