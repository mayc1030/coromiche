<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Formulario de configuración de la integración con Zendesk.
 */
class ConfigZendeskForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'michelob_corona_bot_config_zendesk';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['michelob_corona_bot_zendesk.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('michelob_corona_bot_zendesk.settings');

    $form['elements'] = [
      '#type' => 'vertical_tabs',
    ];

    // ── Credenciales Zendesk ──────────────────────────────────────────────
    $form['zendesk_api'] = [
      '#type'  => 'details',
      '#title' => $this->t('Credenciales Zendesk API'),
      '#group' => 'elements',
      '#tree'  => TRUE,
    ];

    $form['zendesk_api']['subdomain'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('Subdominio'),
      '#default_value' => $config->get('zendesk_subdomain') ?? '',
      '#description'   => $this->t('Ej: <code>miempresa</code> para <em>miempresa.zendesk.com</em>'),
      '#required'      => TRUE,
    ];

    $form['zendesk_api']['email'] = [
      '#type'          => 'email',
      '#title'         => $this->t('Email del agente API'),
      '#default_value' => $config->get('zendesk_email') ?? '',
      '#description'   => $this->t('Correo del usuario Zendesk con permisos de API.'),
      '#required'      => TRUE,
    ];

    $form['zendesk_api']['api_token'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('API Token'),
      '#default_value' => $config->get('zendesk_api_token') ?? '',
      '#description'   => $this->t('Token generado en Zendesk → Admin → Canales → API.'),
      '#required'      => TRUE,
    ];

    // ── Webhook ───────────────────────────────────────────────────────────
    $form['zendesk_webhook'] = [
      '#type'  => 'details',
      '#title' => $this->t('Configuración Webhook (Asesor → Usuario)'),
      '#group' => 'elements',
      '#tree'  => TRUE,
    ];

    $form['zendesk_webhook']['webhook_token'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('Token secreto del webhook'),
      '#default_value' => $config->get('zendesk_webhook_token') ?? '',
      '#description'   => $this->t('
        Token de seguridad que Zendesk debe enviar en cada petición al webhook.<br>
        URL del webhook: <code>/api/michelob-corona/zendesk/advisor-message</code><br>
        Body template Zendesk:<br>
        <code>{ "ticket_id": "{{ticket.id}}", "message": "{{ticket.latest_comment_html_stripped}}", "token": "TU_TOKEN" }</code>
      '),
      '#required'      => TRUE,
    ];

    $form['zendesk_webhook']['default_bot_type'] = [
      '#type'          => 'textfield',
      '#title'         => $this->t('Bot type por defecto'),
      '#default_value' => $config->get('zendesk_default_bot_type') ?? 'main',
      '#description'   => $this->t('Identificador del bot que se usará si no se especifica otro (ej: <code>main</code>).'),
      '#required'      => TRUE,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $api     = $form_state->getValue('zendesk_api');
    $webhook = $form_state->getValue('zendesk_webhook');

    $this->config('michelob_corona_bot_zendesk.settings')
      ->set('zendesk_subdomain', trim($api['subdomain']))
      ->set('zendesk_email', trim($api['email']))
      ->set('zendesk_api_token', trim($api['api_token']))
      ->set('zendesk_webhook_token', trim($webhook['webhook_token']))
      ->set('zendesk_default_bot_type', trim($webhook['default_bot_type']))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
