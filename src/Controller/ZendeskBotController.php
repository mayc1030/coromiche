<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controlador Zendesk: webhook entrante + funciones estáticas del bot.
 */
class ZendeskBotController extends ControllerBase {

  /**
   * Valida o crea un ticket de Zendesk para el usuario actual.
   *
   * Llamar desde el flow del bot cuando el usuario solicita hablar con un asesor.
   *
   * Retorno:
   *   1 = error
   *   2 = ticket nuevo creado (usuario en cola por primera vez)
   *   3 = ticket existente actualizado (usuario ya estaba en cola)
   *
   * Variables esperadas en $variables:
   *   - users_field_data.user_id  → ID del usuario
   *   - zendesk_message           → mensaje para el asesor (opcional)
   *   - users_field_data.zendesk_message → alternativa si lo guarda el bot
   */
  public static function validateZendeskTicket(
    $variables,
    $fromPhone = NULL,
    $typebot = NULL,
  ) {
    try {
      $userId = $variables['users_field_data']['user_id'] ?? NULL;

      if (empty($userId) || empty($fromPhone)) {
        \Drupal::logger('michelob_corona_bot')->warning(
          'validateZendeskTicket: falta user_id o fromPhone.'
        );
        return 1;
      }

      $message = trim(
        $variables['zendesk_message']
          ?? $variables['users_field_data']['zendesk_message']
          ?? 'El usuario solicita hablar con un asesor.'
      );

      $botType = $typebot ?? 'main';

      /** @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\ZendeskService $zendesk */
      $zendesk = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.zendesk');

      $existing = $zendesk->checkExistingTicket($fromPhone);

      if ($existing) {
        $zendesk->addCommentToTicket($existing['zendesk_ticket_id'], $message, $fromPhone);
        return 3;
      }

      $ticketId = $zendesk->createTicket($fromPhone, (int) $userId, $message, $botType);

      return $ticketId ? 2 : 1;
    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot')->error(
        'validateZendeskTicket: @e',
        ['@e' => $e->getMessage()]
      );
      return 1;
    }
  }

  // ──────────────────────────────────────────────────────────────────────────
  // Handler de usuario en espera (llamado desde WhatsappCloudApi150Controller)
  // ──────────────────────────────────────────────────────────────────────────

  /**
   * Reenvía a Zendesk el mensaje de un usuario que está en espera de asesor.
   *
   * Esta función es la que se configura en el campo "Función a ejecutar cuando
   * el usuario escribe estando en espera" del SettingsForm del bot:
   */
  public static function onWaitingMessage(
    string $fromPhone,
    mixed $receiveMessage,
    string $typebot,
  ): void {
    try {
      // Solo procesamos mensajes de texto.
      if (!is_string($receiveMessage) || empty(trim($receiveMessage))) {
        return;
      }

      /** @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\ZendeskService $zendesk */
      $zendesk  = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.zendesk');
      $existing = $zendesk->checkExistingTicket($fromPhone);

      if (!$existing) {
        \Drupal::logger('michelob_corona_bot_zendesk')->warning(
          'onWaitingMessage: no hay ticket abierto para @phone.', ['@phone' => $fromPhone]
        );
        return;
      }

      $zendesk->addCommentToTicket($existing['zendesk_ticket_id'], trim($receiveMessage), $fromPhone);
    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot_zendesk')->error(
        'onWaitingMessage: @e', ['@e' => $e->getMessage()]
      );
    }
  }

  // ──────────────────────────────────────────────────────────────────────────
  // Webhook: Zendesk → WhatsApp (asesor responde al usuario)
  // ──────────────────────────────────────────────────────────────────────────

  /**
   * Recibe eventos de Zendesk: comentario del asesor O cambio de estado del ticket.
   *
   * Configurar en Zendesk → Admin → Webhooks:
   *
   * El token secreto va en el header HTTP personalizado: X-Webhook-Token
   */
  public function advisorMessage(Request $request): JsonResponse {
    try {
      $data = json_decode($request->getContent(), TRUE);

      // Obtener el ticket ID (detail.id en eventos nativos de Zendesk).
      $ticketId = trim($data['detail']['id'] ?? '');
      if (empty($ticketId) && !empty($data['subject'])) {
        preg_match('/zen:ticket:(\d+)/', $data['subject'], $m);
        $ticketId = $m[1] ?? '';
      }

      if (empty($ticketId)) {
        return new JsonResponse(['success' => FALSE, 'error' => 'Ticket ID no encontrado.'], 400);
      }

      // Validar token del header antes de procesar nada.
      $token = trim($request->headers->get('X-Webhook-Token', ''));

      /** @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\ZendeskService $zendeskService */
      $zendeskService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.zendesk');

      if (!$zendeskService->validateWebhookToken($token)) {
        \Drupal::logger('michelob_corona_bot_zendesk')->warning(
          'advisorMessage: token inválido para ticket @id.', ['@id' => $ticketId]
        );
        return new JsonResponse(['success' => FALSE, 'error' => 'Token inválido.'], 403);
      }

      // Buscar la conversación en BD local.
      $conversation = $zendeskService->getConversationByTicketId($ticketId);
      if (!$conversation) {
        return new JsonResponse(['success' => FALSE, 'error' => 'Conversación no encontrada.'], 404);
      }

      // ── Evento: ticket cerrado / resuelto ────────────────────────────────
      // Zendesk envía: event.current = "SOLVED" | "CLOSED" (mayúsculas)
      $newStatus = strtolower($data['event']['current'] ?? '');
      if (in_array($newStatus, ['solved', 'closed'], TRUE)) {
        $zendeskService->updateTicketStatus($ticketId, 'closed');
        $zendeskService->sendWhatsAppMessage(
          $conversation['phone'],
          'Tu caso fue atendido y cerrado por el asesor. Si necesitas más ayuda, escríbenos de nuevo.',
          $conversation['bot_type']
        );
        return new JsonResponse(['success' => TRUE, 'event' => 'ticket_closed']);
      }

      // ── Evento: comentario nuevo ─────────────────────────────────────────
      $message = trim($data['event']['comment']['body'] ?? '');
      $isStaff = $data['event']['comment']['author']['is_staff'] ?? FALSE;

      if (empty($message)) {
        return new JsonResponse(['success' => TRUE, 'skipped' => TRUE], 200);
      }

      // Ignorar comentarios del propio usuario (no reenviar al usuario lo que él ya escribió).
      if (!$isStaff) {
        return new JsonResponse(['success' => TRUE, 'skipped' => TRUE], 200);
      }

      $sent = $zendeskService->sendWhatsAppMessage(
        $conversation['phone'],
        $message,
        $conversation['bot_type']
      );

      return new JsonResponse(['success' => $sent], $sent ? 200 : 500);
    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot_zendesk')->error(
        'advisorMessage: @e', ['@e' => $e->getMessage()]
      );
      return new JsonResponse(['success' => FALSE, 'error' => 'Error interno.'], 500);
    }
  }

}
