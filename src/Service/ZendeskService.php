<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

use Drupal\Core\Database\Connection;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;

/**
 * Servicio de integración con Zendesk para el chatbot Michelob Corona.
 *
 * Flujo usuario → asesor:
 *   checkExistingTicket() → si no existe → createTicket()
 *                         → si existe   → addCommentToTicket()
 *
 * Flujo asesor → usuario (webhook Zendesk):
 *   getConversationByTicketId() → sendWhatsAppMessage()
 */
class ZendeskService {

  const TABLE = 'michelob_corona_bot_zendesk_conversation';

  /**
   * HTTP client.
   *
   * @var \GuzzleHttp\ClientInterface
   */
  protected $httpClient;

  /**
   * Logger factory.
   *
   * @var \Drupal\Core\Logger\LoggerChannelFactoryInterface
   */
  protected $loggerFactory;

  /**
   * Config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * Database connection.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  public function __construct(
    ClientInterface $httpClient,
    LoggerChannelFactoryInterface $loggerFactory,
    ConfigFactoryInterface $configFactory,
    Connection $database,
  ) {
    $this->httpClient = $httpClient;
    $this->loggerFactory = $loggerFactory;
    $this->configFactory = $configFactory;
    $this->database = $database;
  }

  /**
   * Retorna el logger del módulo.
   */
  protected function logger() {
    return $this->loggerFactory->get('michelob_corona_bot_zendesk');
  }

  /**
   * Retorna las credenciales de Zendesk desde la config del módulo.
   *
   * @return array
   *   Claves: subdomain, email, api_token, webhook_token, default_bot_type.
   */
  protected function getZendeskConfig(): array {
    $config = $this->configFactory->get('michelob_corona_bot_zendesk.settings');
    return [
      'subdomain'        => $config->get('zendesk_subdomain') ?? '',
      'email'            => $config->get('zendesk_email') ?? '',
      'api_token'        => $config->get('zendesk_api_token') ?? '',
      'webhook_token'    => $config->get('zendesk_webhook_token') ?? '',
      'default_bot_type' => $config->get('zendesk_default_bot_type') ?? 'main',
    ];
  }

  /**
   * Construye la URL base de la API de Zendesk.
   *
   * Acepta tanto el subdomain puro ("150porciento") como el dominio completo
   * ("150porciento.zendesk.com") para evitar URLs duplicadas.
   */
  protected function zendeskApiUrl(string $path, string $subdomain): string {
    // Normalizar: quitar ".zendesk.com" si ya viene incluido.
    $subdomain = preg_replace('/\.zendesk\.com$/i', '', trim($subdomain));
    return "https://{$subdomain}.zendesk.com/api/v2/{$path}";
  }

  /**
   * Construye el header de autenticación Basic para Zendesk.
   */
  protected function zendeskAuthHeader(string $email, string $apiToken): string {
    return 'Basic ' . base64_encode("{$email}/token:{$apiToken}");
  }

  // ──────────────────────────────────────────────────────────────────────────
  // Consultas a BD local
  // ──────────────────────────────────────────────────────────────────────────

  /**
   * Busca en la BD local si existe un ticket abierto para el teléfono dado.
   *
   * @param string $phone
   *   Número de teléfono del usuario.
   *
   * @return array|null
   *   Array con los campos del registro o NULL si no existe ticket abierto.
   */
  public function checkExistingTicket(string $phone): ?array {
    try {
      $record = $this->database->select(self::TABLE, 'z')
        ->fields('z')
        ->condition('phone', $phone)
        ->condition('status', 'open')
        ->orderBy('id', 'DESC')
        ->range(0, 1)
        ->execute()
        ->fetchAssoc();

      return $record ?: NULL;
    }
    catch (\Exception $e) {
      $this->logger()->error('checkExistingTicket: @e', ['@e' => $e->getMessage()]);
      return NULL;
    }
  }

  /**
   * Busca en la BD local la conversación asociada a un ticket de Zendesk.
   *
   * @param string $ticketId
   *   ID del ticket en Zendesk.
   *
   * @return array|null
   *   Array con los campos (phone, bot_type, user_id, status) o NULL.
   */
  public function getConversationByTicketId(string $ticketId): ?array {
    try {
      $record = $this->database->select(self::TABLE, 'z')
        ->fields('z')
        ->condition('zendesk_ticket_id', $ticketId)
        ->execute()
        ->fetchAssoc();

      return $record ?: NULL;
    }
    catch (\Exception $e) {
      $this->logger()->error('getConversationByTicketId: @e', ['@e' => $e->getMessage()]);
      return NULL;
    }
  }

  /**
   * Actualiza el estado de un ticket en la BD local.
   *
   * @param string $ticketId
   *   ID del ticket en Zendesk.
   * @param string $status
   *   Nuevo estado: open, pending, closed.
   */
  public function updateTicketStatus(string $ticketId, string $status): void {
    try {
      $this->database->update(self::TABLE)
        ->fields(['status' => $status])
        ->condition('zendesk_ticket_id', $ticketId)
        ->execute();
    }
    catch (\Exception $e) {
      $this->logger()->error('updateTicketStatus: @e', ['@e' => $e->getMessage()]);
    }
  }

  // ──────────────────────────────────────────────────────────────────────────
  // Gestión de usuarios en Zendesk
  // ──────────────────────────────────────────────────────────────────────────

  /**
   * Busca en Zendesk un end-user por teléfono. Si no existe, lo crea.
   *
   * Esto permite que los comentarios del usuario aparezcan atribuidos a él
   * en Zendesk, y no al agente que hace la llamada API.
   *
   * @param string $phone
   *   Número de teléfono (formato internacional, sin +).
   *
   * @return string|null
   *   ID del usuario en Zendesk, o NULL si no se pudo obtener.
   */
  public function findOrCreateEndUser(string $phone): ?string {
    try {
      $cfg = $this->getZendeskConfig();

      // Buscar por teléfono.
      $searchUrl = $this->zendeskApiUrl('users/search?query=phone:' . urlencode($phone), $cfg['subdomain']);
      $response  = $this->httpClient->request('GET', $searchUrl, [
        'headers' => [
          'Authorization' => $this->zendeskAuthHeader($cfg['email'], $cfg['api_token']),
          'Content-Type'  => 'application/json',
        ],
      ]);

      $data  = json_decode($response->getBody()->getContents(), TRUE);
      $users = $data['users'] ?? [];

      if (!empty($users)) {
        return (string) $users[0]['id'];
      }

      // No existe: crear end-user.
      $createResponse = $this->httpClient->request('POST', $this->zendeskApiUrl('users', $cfg['subdomain']), [
        'headers' => [
          'Authorization' => $this->zendeskAuthHeader($cfg['email'], $cfg['api_token']),
          'Content-Type'  => 'application/json',
        ],
        'json' => [
          'user' => [
            'name'  => 'WhatsApp ' . $phone,
            'phone' => $phone,
            'role'  => 'end-user',
          ],
        ],
      ]);

      $created = json_decode($createResponse->getBody()->getContents(), TRUE);
      $newId   = (string) ($created['user']['id'] ?? '');

      if (empty($newId)) {
        $this->logger()->warning('findOrCreateEndUser: no se obtuvo ID al crear usuario @phone.', ['@phone' => $phone]);
        return NULL;
      }

      $this->logger()->info('findOrCreateEndUser: usuario creado @id para @phone.', [
        '@id'    => $newId,
        '@phone' => $phone,
      ]);

      return $newId;
    }
    catch (RequestException $e) {
      $this->logger()->error('findOrCreateEndUser HTTP error: @e', ['@e' => $e->getMessage()]);
      return NULL;
    }
    catch (\Exception $e) {
      $this->logger()->error('findOrCreateEndUser: @e', ['@e' => $e->getMessage()]);
      return NULL;
    }
  }

  // ──────────────────────────────────────────────────────────────────────────
  // Llamadas a la API de Zendesk
  // ──────────────────────────────────────────────────────────────────────────

  /**
   * Crea un ticket en Zendesk y lo guarda en la BD local.
   *
   * @param string $phone
   *   Teléfono del usuario.
   * @param int $userId
   *   ID del usuario en la tabla del bot.
   * @param string $message
   *   Mensaje inicial del usuario.
   * @param string $botType
   *   Identificador del bot (para saber por dónde responder al usuario).
   *
   * @return string|null
   *   ID del ticket creado en Zendesk, o NULL en caso de error.
   */
  public function createTicket(string $phone, int $userId, string $message, string $botType = 'main'): ?string {
    try {
      $cfg = $this->getZendeskConfig();

      if (empty($cfg['subdomain']) || empty($cfg['email']) || empty($cfg['api_token'])) {
        $this->logger()->warning('createTicket: credenciales de Zendesk no configuradas.');
        return NULL;
      }

      // Obtener el ID del end-user en Zendesk para atribuirle el comentario.
      $endUserId = $this->findOrCreateEndUser($phone);

      $comment = ['body' => $message, 'public' => TRUE];
      if ($endUserId) {
        $comment['author_id'] = (int) $endUserId;
      }

      $body = [
        'ticket' => [
          'subject'   => "Soporte WhatsApp – {$phone}",
          'comment'   => $comment,
          'requester' => [
            'name'  => "Usuario WhatsApp {$phone}",
            'phone' => $phone,
          ],
          'tags'   => ['whatsapp', 'michelob_corona'],
          'status' => 'new',
        ],
      ];

      $response = $this->httpClient->request('POST', $this->zendeskApiUrl('tickets', $cfg['subdomain']), [
        'headers' => [
          'Authorization' => $this->zendeskAuthHeader($cfg['email'], $cfg['api_token']),
          'Content-Type'  => 'application/json',
        ],
        'json' => $body,
      ]);

      $data = json_decode($response->getBody()->getContents(), TRUE);
      $ticketId = (string) ($data['ticket']['id'] ?? '');

      if (empty($ticketId)) {
        $this->logger()->error('createTicket: Zendesk no devolvió ticket ID.');
        return NULL;
      }

      // Guardar en BD local.
      $this->database->insert(self::TABLE)
        ->fields([
          'user_id'           => $userId,
          'phone'             => $phone,
          'zendesk_ticket_id' => $ticketId,
          'bot_type'          => $botType,
          'status'            => 'open',
        ])
        ->execute();

      $this->logger()->info('createTicket: ticket @id creado para teléfono @phone.', [
        '@id'    => $ticketId,
        '@phone' => $phone,
      ]);

      return $ticketId;
    }
    catch (RequestException $e) {
      $this->logger()->error('createTicket HTTP error: @e', ['@e' => $e->getMessage()]);
      return NULL;
    }
    catch (\Exception $e) {
      $this->logger()->error('createTicket: @e', ['@e' => $e->getMessage()]);
      return NULL;
    }
  }

  /**
   * Agrega un comentario del usuario a un ticket existente en Zendesk.
   *
   * @param string $ticketId
   *   ID del ticket en Zendesk.
   * @param string $message
   *   Mensaje del usuario.
   * @param string $phone
   *   Teléfono del usuario.
   *
   * @return bool
   *   TRUE si el comentario se agregó correctamente.
   */
  public function addCommentToTicket(string $ticketId, string $message, string $phone = ''): bool {
    try {
      $cfg = $this->getZendeskConfig();

      if (empty($cfg['subdomain']) || empty($cfg['email']) || empty($cfg['api_token'])) {
        $this->logger()->warning('addCommentToTicket: credenciales de Zendesk no configuradas.');
        return FALSE;
      }

      // Atribuir el comentario al end-user si tenemos el teléfono.
      $comment = ['body' => $message, 'public' => TRUE];
      if (!empty($phone)) {
        $endUserId = $this->findOrCreateEndUser($phone);
        if ($endUserId) {
          $comment['author_id'] = (int) $endUserId;
        }
      }

      $body = [
        'ticket' => [
          'comment' => $comment,
          'status'  => 'open',
        ],
      ];

      $this->httpClient->request('PUT', $this->zendeskApiUrl("tickets/{$ticketId}", $cfg['subdomain']), [
        'headers' => [
          'Authorization' => $this->zendeskAuthHeader($cfg['email'], $cfg['api_token']),
          'Content-Type'  => 'application/json',
        ],
        'json' => $body,
      ]);

      $this->logger()->info('addCommentToTicket: comentario agregado al ticket @id.', ['@id' => $ticketId]);
      return TRUE;
    }
    catch (RequestException $e) {
      $this->logger()->error('addCommentToTicket HTTP error: @e', ['@e' => $e->getMessage()]);
      return FALSE;
    }
    catch (\Exception $e) {
      $this->logger()->error('addCommentToTicket: @e', ['@e' => $e->getMessage()]);
      return FALSE;
    }
  }

  // ──────────────────────────────────────────────────────────────────────────
  // Envío de mensaje WhatsApp al usuario (asesor → usuario)
  // ──────────────────────────────────────────────────────────────────────────

  /**
   * Envía un mensaje de WhatsApp al usuario usando el módulo whatsapp_cloud_api_150.
   *
   * Utiliza la configuración del bot indicado para obtener las credenciales
   * (authToken, phoneId, cloudVersion) y hace la llamada directa a la
   * Graph API de Meta para enviar un mensaje de texto libre.
   *
   * @param string $phone
   *   Número de teléfono del destinatario (formato internacional sin +).
   * @param string $message
   *   Texto a enviar.
   * @param string $botType
   *   Identificador del bot (main u otro) para obtener las credenciales correctas.
   *
   * @return bool
   *   TRUE si el mensaje se envió correctamente.
   */
  public function sendWhatsAppMessage(string $phone, string $message, string $botType = 'main'): bool {
    try {
      $configName = $botType === 'main'
        ? 'whatsapp_cloud_api_150.settings'
        : 'whatsapp_cloud_api_150.settings_' . $botType;

      $waConfig = $this->configFactory->get($configName);
      $authToken = $waConfig->get('authToken') ?? '';
      $phoneId = $waConfig->get('phoneId') ?? '';
      $cloudVersion = $waConfig->get('cloudVersion') ?? 'v17.0';

      if (empty($authToken) || empty($phoneId)) {
        $this->logger()->error('sendWhatsAppMessage: credenciales de WhatsApp no configuradas para bot "@bot".', [
          '@bot' => $botType,
        ]);
        return FALSE;
      }

      $url = "https://graph.facebook.com/{$cloudVersion}/{$phoneId}/messages";

      $body = [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $phone,
        'type'              => 'text',
        'text'              => [
          'preview_url' => FALSE,
          'body'        => $message,
        ],
      ];

      $this->httpClient->request('POST', $url, [
        'headers' => [
          'Authorization' => 'Bearer ' . $authToken,
          'Content-Type'  => 'application/json',
        ],
        'json' => $body,
      ]);

      $this->logger()->info('sendWhatsAppMessage: mensaje enviado a @phone vía bot @bot.', [
        '@phone' => $phone,
        '@bot'   => $botType,
      ]);

      return TRUE;
    }
    catch (RequestException $e) {
      $this->logger()->error('sendWhatsAppMessage HTTP error: @e', ['@e' => $e->getMessage()]);
      return FALSE;
    }
    catch (\Exception $e) {
      $this->logger()->error('sendWhatsAppMessage: @e', ['@e' => $e->getMessage()]);
      return FALSE;
    }
  }

  /**
   * Valida el token secreto del webhook entrante de Zendesk.
   *
   * @param string $token
   *   Token recibido en la petición.
   *
   * @return bool
   *   TRUE si el token es válido.
   */
  public function validateWebhookToken(string $token): bool {
    $cfg = $this->getZendeskConfig();
    $expected = $cfg['webhook_token'] ?? '';

    if (empty($expected)) {
      $this->logger()->warning('validateWebhookToken: zendesk_webhook_token no configurado. Petición rechazada.');
      return FALSE;
    }

    return hash_equals($expected, $token);
  }

}
