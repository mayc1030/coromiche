<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Servicio para obtener códigos o cupones desde la plataforma BEES.
 *
 * Basado en la documentación de Swagger de BEES Coupons Service:
 * URL Referencia: https://services-uat.bees-platform.dev/bees-coupons-service/swagger-ui/index.html#/
 */
class BeesCouponService {

  /**
   * El cliente HTTP de Guzzle para realizar peticiones.
   *
   * @var \GuzzleHttp\ClientInterface
   */
  protected $httpClient;

  /**
   * El servicio de logging de Drupal para este módulo.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * La configuración del bot.
   *
   * @var \Drupal\Core\Config\ImmutableConfig
   */
  protected $botConfig;

  /**
   * Constructor del servicio.
   *
   * @param \GuzzleHttp\ClientInterface $http_client
   *   El cliente HTTP nativo de Drupal (Guzzle).
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   La factoría de logs de Drupal para instanciar nuestro canal.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   La factoría de configuración.
   */
  public function __construct(ClientInterface $http_client, LoggerChannelFactoryInterface $logger_factory, ConfigFactoryInterface $config_factory) {
    $this->httpClient = $http_client;
    $this->logger = $logger_factory->get('whatsapp_controller_functions_michelob_corona_bot');
    $this->botConfig = $config_factory->get('michelob_corona_bot_config_general.settings');
  }

  /**
   * Autenticación con BEES para obtener token M2M.
   */
  public function getAuthToken(): ?string {
    try {

      $base_url = $this->botConfig->get('bees_api_url');
      $parsed_url = parse_url($base_url);
      $base_url_host = ($parsed_url['scheme'] ?? 'https') . '://' . ($parsed_url['host']);
      $endpoint = $base_url_host . '/api/auth/token';

      $client_id = $this->botConfig->get('bees_client_id');
      $client_secret = $this->botConfig->get('bees_client_secret');

      $response = $this->httpClient->request('POST', $endpoint, [
        'form_params' => [
          'client_id' => $client_id,
          'client_secret' => $client_secret,
          'scope' => 'openid',
          'grant_type' => 'client_credentials',
        ],
        'headers' => [
          'requestTraceId' => 'drupal_michelob_' . uniqid(),
        ],
        'timeout' => 10,
      ]);

      if ($response->getStatusCode() === 200) {
        $body = json_decode($response->getBody()->getContents(), TRUE);
        return $body['access_token'] ?? ($body['token'] ?? NULL);
      }
    }
    catch (\Exception $e) {
      $this->logger->error('Error obteniendo auth token de BEES: @e', [
        '@e' => $e->getMessage(),
      ]);
    }
    return NULL;
  }

  /**
   * Genera un cupón para un consumidor a través de la plataforma BEES.
   *
   * Realiza un POST a:
   * {bees_api_url}/v1/coupons/campaigns/{campaignId}/promotions/{promotionId}
   *
   * @param string $consumer_id
   *   Identificador del consumidor en BEES (ej: "687a84566520e06515fe61ffa").
   * @param int|string $user_id
   *   Identificador del usuario en MySQL (ej: 3436354).
   * @param string|null $campaign_id
   *   ID de la campaña. Si es NULL, se lee de la configuración 'bees_campaign_id'.
   * @param string|null $promotion_id
   *   ID de la promoción. Si es NULL, se lee de la configuración 'bees_promotion_id'.
   *
   * @return array|null
   *   Array con la respuesta del API de BEES si fue exitosa, o NULL en caso de error.
   */
  public function generateCoupon(string $consumer_id, $user_id, ?string $campaign_id = NULL, ?string $promotion_id = NULL): ?array {
    try {
      // 1. Obtener token de autenticación.
      $token = $this->getAuthToken();
      if (empty($token)) {
        $this->logger->error('generateCoupon: No se pudo obtener el token de autenticación.');
        return NULL;
      }

      // 2. Resolver campaignId y promotionId desde config si no se pasan.
      $campaign_id = $campaign_id ?? $this->botConfig->get('bees_campaign_id');
      $promotion_id = $promotion_id ?? $this->botConfig->get('bees_promotion_id');

      if (empty($campaign_id) || empty($promotion_id)) {
        $this->logger->error('generateCoupon: Faltan campaign_id o promotion_id.');
        return NULL;
      }

      // 3. Construir la URL del endpoint.
      $base_url = rtrim($this->botConfig->get('bees_api_url'), '/');
      $endpoint = sprintf(
        '%s/v1/coupons/campaigns/%s/promotions/%s',
        $base_url,
        $campaign_id,
        $promotion_id
      );

      // 4. Obtener el país configurado.
      $country = $this->botConfig->get('bees_country') ?? 'MX';

      // 5. Realizar la petición POST.
      $response = $this->httpClient->request('POST', $endpoint, [
        'headers' => [
          'Authorization' => 'Bearer ' . $token,
          'Content-Type' => 'application/json',
          'requestTraceId' => 'drupal_michelob_' . uniqid(),
          'Country' => $country,
        ],
        'json' => [
          'consumerId' => $consumer_id,
          'consumerIdMysql' => (int) $user_id,
        ],
        'timeout' => 15,
      ]);

      $status_code = $response->getStatusCode();
      $body = json_decode($response->getBody()->getContents(), TRUE);

      if ($status_code >= 200 && $status_code < 300) {
        $this->logger->info('generateCoupon: Cupón generado exitosamente para consumerId=@cid', [
          '@cid' => $consumer_id,
        ]);
        return $body;
      }

      $this->logger->warning('generateCoupon: Respuesta inesperada @code: @body', [
        '@code' => $status_code,
        '@body' => json_encode($body),
      ]);
    }
    catch (RequestException $e) {
      $response_body = '';
      if ($e->hasResponse()) {
        $response_body = $e->getResponse()->getBody()->getContents();
      }
      $this->logger->error('generateCoupon: RequestException: @msg | Response: @resp', [
        '@msg' => $e->getMessage(),
        '@resp' => $response_body,
      ]);
    }
    catch (\Exception $e) {
      $this->logger->error('generateCoupon: Error inesperado: @e', [
        '@e' => $e->getMessage(),
      ]);
    }

    return NULL;
  }

  /**
   * Obtiene un cupón para un usuario (wrapper de conveniencia).
   *
   * @param string $user_id
   *   ID del usuario de WhatsApp.
   * @param array $extra_data
   *   Datos adicionales, puede incluir:
   *   - 'consumer_id': string, ID del consumidor BEES.
   *   - 'user_id': int|string, ID del usuario en MySQL.
   *   - 'campaign_id': string (opcional), ID de la campaña.
   *   - 'promotion_id': string (opcional), ID de la promoción.
   *
   * @return array|null
   *   Respuesta del API o NULL.
   */
  public function getCoupon(string $user_id = '', array $extra_data = []): ?array {
    $consumer_id = $extra_data['consumer_id'] ?? $user_id;
    $uid = $extra_data['user_id'] ?? 0;
    $campaign_id = $extra_data['campaign_id'] ?? NULL;
    $promotion_id = $extra_data['promotion_id'] ?? NULL;

    return $this->generateCoupon($consumer_id, $uid, $campaign_id, $promotion_id);
  }

}
