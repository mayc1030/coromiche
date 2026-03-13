<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Database\Connection;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure General settings for Corona 100 eBot.
 */
class ConfigGeneralForm extends ConfigFormBase {

  /**
   * Database connection.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  /**
   * {@inheritdoc}
   */
  public function __construct($config_factory, Connection $database) {
    parent::__construct($config_factory);
    $this->database = $database;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('config.factory'),
      $container->get('database')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId()
  {
    return 'michelob_corona_bot_config_general';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames()
  {
    return ['michelob_corona_bot_config_general.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state)
  {
    $config = $this->config('michelob_corona_bot_config_general.settings');

    $form['elements'] = [
      '#type' => 'vertical_tabs',
    ];

    $form['config_general'] = [
      '#type' => 'details',
      '#title' => $this->t('Configuración General API'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $form['config_general']['api_key'] = [
      '#type' => 'textfield',
      '#title' => $this->t('API Key'),
      '#description' => $this->t('API Key para el acceso a los endpoints'),
      '#default_value' => $config->get('api_key'),
      '#required' => TRUE,
    ];

    $form['config_general']['google_maps_api_key'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Google Maps API Key'),
      '#description' => $this->t('API Key de Google Maps para Geocoding (búsqueda de tiendas por dirección)'),
      '#default_value' => $config->get('google_maps_api_key'),
      '#required' => FALSE,
    ];

    $form['config_general']['minimum_age'] = [
      '#type' => 'number',
      '#title' => $this->t('Edad mínima permitida'),
      '#description' => $this->t('Edad mínima permitida para participar'),
      '#default_value' => $config->get('minimum_age') ?? 18,
      '#min' => 1,
      '#step' => 1,
      '#required' => TRUE,
    ];

    $form['config_general']['city_blocked'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Ciudades bloqueadas'),
      '#default_value' => $config->get('city_blocked') ?? 'torreón',
      '#required' => TRUE,
      '#description' => $this->t('Ciudades bloqueadas para participar. Separadas por comas.'),
    ];

    $form['config_general']['limit_codes'] = [
      '#type' => 'number',
      '#title' => $this->t('Límite de códigos por usuario por día'),
      '#default_value' => $config->get('limit_codes') ?? 1,
      '#min' => 1,
      '#step' => 1,
      '#required' => TRUE,
    ];
    $form['config_general']['limit_codes_campana'] = [
      '#type' => 'number',
      '#title' => $this->t('Límite de códigos por usuario en la campaña'),
      '#default_value' => $config->get('limit_codes_campana') ?? 100,
      '#required' => TRUE,
      '#description' => $this->t('Límite de códigos que un usuario puede registrar durante toda la campaña.'),
    ];

    $form['config_general']['limit_failed_attempts'] = [
      '#type' => 'number',
      '#title' => $this->t('Límite de intentos fallidos por usuario'),
      '#default_value' => $config->get('limit_failed_attempts') ?? 3,
      '#min' => 1,
      '#step' => 1,
      '#required' => TRUE,
      '#description' => $this->t('Maximo de intentos fallidos permitidos antes de aplicar un bloqueo.'),
    ];

    $form['config_general']['failed_attempts_block_amount'] = [
      '#type' => 'number',
      '#title' => $this->t('Tiempo de bloqueo por intentos fallidos'),
      '#default_value' => $config->get('failed_attempts_block_amount') ?? 30,
      '#min' => 1,
      '#step' => 1,
      '#required' => TRUE,
      '#description' => $this->t('Cantidad de tiempo que el usuario estará bloqueado.'),
    ];

    $form['config_general']['failed_attempts_block_unit'] = [
      '#type' => 'select',
      '#title' => $this->t('Unidad de tiempo para el bloqueo'),
      '#options' => [
        'minutes' => $this->t('Minutos'),
        'hours'   => $this->t('Horas'),
        'days'    => $this->t('Días'),
      ],
      '#default_value' => $config->get('failed_attempts_block_unit') ?? 'minutes',
      '#required' => TRUE,
    ];

    $form['config_general']['allowed_wins_per_user'] = [
      '#type' => 'number',
      '#title' => $this->t('Cantidad máxima de premios por usuario por día'),
      '#default_value' => $config->get('allowed_wins_per_user') ?? 1,
      '#min' => 1,
      '#step' => 1,
      '#required' => TRUE,
    ];

    $form['config_cdp'] = [
      '#type' => 'details',
      '#title' => $this->t('Configuración CDP'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $form['config_cdp']['name_cdp'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nombre log CDP'),
      '#default_value' => $config->get('name_cdp'),
      '#required' => TRUE,
    ];

    $form['config_cdp']['pais_cdp'] = [
      '#type' => 'textfield',
      '#title' => $this->t('País CDP'),
      '#default_value' => $config->get('pais_cdp'),
      '#required' => TRUE,
    ];

    $form['config_cdp']['marca_cdp'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Marca CDP'),
      '#default_value' => $config->get('marca_cdp'),
      '#required' => TRUE,
    ];

    $form['config_cdp']['campana'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Campaña CDP'),
      '#default_value' => $config->get('cdp_campaign'),
      '#required' => TRUE,
    ];

    $form['config_cdp']['link_prod'] = [
      '#type' => 'textfield',
      '#title' => $this->t('URL de produccion'),
      '#default_value' => $config->get('cdp_link_prod'),
      '#required' => TRUE,
    ];

    $form['config_bees'] = [
      '#type' => 'details',
      '#title' => $this->t('Configuración BEES API'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $form['config_bees']['api_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('API URL'),
      '#default_value' => $config->get('bees_api_url') ?? 'https://services-uat.bees-platform.dev/bees-coupons-service',
      '#required' => TRUE,
      '#description' => $this->t('URL base de la API de BEES.'),
    ];

    $form['config_bees']['client_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Client ID'),
      '#default_value' => $config->get('bees_client_id'),
      '#required' => TRUE,
      '#description' => $this->t('Client ID para la autenticación en BEES.'),
    ];

    $form['config_bees']['client_secret'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Client Secret'),
      '#default_value' => $config->get('bees_client_secret'),
      '#required' => TRUE,
      '#description' => $this->t('Client Secret para la autenticación en BEES.'),
    ];

    $form['config_bees']['campaign_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Campaign ID'),
      '#default_value' => $config->get('bees_campaign_id'),
      '#required' => TRUE,
      '#description' => $this->t('ID de la campaña para generar cupones en BEES.'),
    ];

    $form['config_bees']['promotion_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Promotion ID'),
      '#default_value' => $config->get('bees_promotion_id'),
      '#required' => TRUE,
      '#description' => $this->t('ID de la promoción para generar cupones en BEES.'),
    ];

    $form['config_bees']['country'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Country'),
      '#default_value' => $config->get('bees_country') ?? 'MX',
      '#required' => TRUE,
      '#description' => $this->t('Código de país para el header de la petición (ej: MX, CO, DO).'),
    ];

    $form['config_reto_gran_premio'] = [
      '#type' => 'details',
      '#title' => $this->t('Configuración Reto Gran Premio'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    $form['config_reto_gran_premio']['participation_threshold'] = [
      '#type' => 'number',
      '#title' => $this->t('Umbral Participaciones'),
      '#description' => $this->t('cuando un usuario alcance este umbral se le habilitara el reto leyenda'),
      '#default_value' => $config->get('participation_threshold'),
      '#min' => 1,
      '#step' => 1,
      '#required' => TRUE,
    ];

    // Contenedor para los campos dinámicos de Leyendas.
    $form['config_reto_gran_premio']['leyendas_wrapper'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'leyendas-fields-wrapper'],
    ];

    // Obtener las leyendas guardadas o inicializar si no hay.
    $leyendas_guardadas = $config->get('leyendas_nombres') ?: [];

    // Obtener la cantidad de campos a mostrar, priorizando form_state en caso de recarga por AJAX.
    $num_leyendas = $form_state->get('num_leyendas');
    if ($num_leyendas === NULL) {
      $num_leyendas = max(1, count($leyendas_guardadas));
      $form_state->set('num_leyendas', $num_leyendas);
    }

    for ($i = 0; $i < $num_leyendas; $i++) {
      $form['config_reto_gran_premio']['leyendas_wrapper']['leyenda_' . $i] = [
        '#type' => 'textfield',
        '#title' => $this->t('Nombre de Leyenda @num', ['@num' => $i + 1]),
        '#default_value' => $leyendas_guardadas[$i] ?? '',
      ];
    }

    // Botón para agregar más campos dinámicamente.
    $form['config_reto_gran_premio']['leyendas_wrapper']['actions']['add_leyenda'] = [
      '#type' => 'submit',
      '#value' => $this->t('Agregar nivel leyenda'),
      '#submit' => ['::addLeyendaSubmit'],
      '#ajax' => [
        'callback' => '::addLeyendaCallback',
        'wrapper' => 'leyendas-fields-wrapper',
      ],
      '#limit_validation_errors' => [],
    ];

    $form['config_redencion_multicanal'] = [
      '#type' => 'details',
      '#title' => $this->t('Redención Multicanal'),
      '#group' => 'elements',
      '#tree' => TRUE,
    ];

    // OXXO.
    $form['config_redencion_multicanal']['oxxo'] = [
      '#type' => 'details',
      '#title' => $this->t('Oxxo'),
      '#open' => TRUE,
    ];

    $form['config_redencion_multicanal']['oxxo']['expiration_hours'] = [
      '#type' => 'number',
      '#title' => $this->t('Vigencia del premio OXXO (en horas)'),
      '#default_value' => $config->get('redencion_multicanal_oxxo_expiration_hours') ?: 24,
      '#description' => $this->t('Indica cuántas horas tiene el usuario para canjear su premio en Oxxo a partir de que lo gana.'),
      '#min' => 1,
    ];
    // Eliminated dynamic OXXO SKU rows logic.

    // TADA.
    $form['config_redencion_multicanal']['tada'] = [
      '#type' => 'details',
      '#title' => $this->t('Tada'),
      '#open' => TRUE,
    ];

    $form['config_redencion_multicanal']['tada']['expiration_hours'] = [
      '#type' => 'number',
      '#title' => $this->t('Vigencia del premio TADA (en horas)'),
      '#default_value' => $config->get('redencion_multicanal_tada_expiration_hours') ?: 24,
      '#description' => $this->t('Indica cuántas horas tiene el usuario para canjear su premio en TADA a partir de que lo gana.'),
      '#min' => 1,
    ];

    // MODELORAMA.
    $form['config_redencion_multicanal']['modelorama'] = [
      '#type' => 'details',
      '#title' => $this->t('Modelorama'),
      '#open' => TRUE,
    ];
    $form['config_redencion_multicanal']['modelorama']['expiration_hours'] = [
      '#type' => 'number',
      '#title' => $this->t('Vigencia del premio MODELORAMA (en horas)'),
      '#default_value' => $config->get('redencion_multicanal_modelorama_expiration_hours') ?: 24,
      '#description' => $this->t('Indica cuántas horas tiene el usuario para canjear su premio en Modelorama a partir de que lo gana.'),
      '#min' => 1,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * Submit handler for the "Agregar otro nombre" button.
   */
  public function addLeyendaSubmit(array &$form, FormStateInterface $form_state) {
    $num_leyendas = $form_state->get('num_leyendas');
    $form_state->set('num_leyendas', $num_leyendas + 1);
    $form_state->setRebuild();
  }

  /**
   * Callback for the AJAX request.
   */
  public function addLeyendaCallback(array &$form, FormStateInterface $form_state) {
    return $form['config_reto_gran_premio']['leyendas_wrapper'];
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state)
  {
    parent::validateForm($form, $form_state);

    $general = $form_state->getValue('config_general');

    $limit_codes = $general['limit_codes'];
    $allowed_wins_per_user = $general['allowed_wins_per_user'];

    if ($allowed_wins_per_user > $limit_codes) {
      $form_state->setErrorByName(
        'allowed_wins_per_user',
        $this->t('La cantidad máxima de premios por usuario no puede ser mayor que el límite de códigos por usuario.')
      );
    }

  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state)
  {
    $general = $form_state->getValue('config_general');
    $redencion_multicanal = $form_state->getValue('config_redencion_multicanal');

    // Recolectar nombres de leyenda excluyendo los campos vacíos.
    $leyendas_nombres = [];
    $reto_gran_premio = $form_state->getValue('config_reto_gran_premio');

    // Extraer los valores guardados en el contenedor dinámico (sin considerar el form completo debido al tree)
    $num_leyendas = $form_state->get('num_leyendas');
    for ($i = 0; $i < $num_leyendas; $i++) {
      if (!empty($reto_gran_premio['leyendas_wrapper']['leyenda_' . $i])) {
        $leyendas_nombres[] = $reto_gran_premio['leyendas_wrapper']['leyenda_' . $i];
      }
    }

    $config = $this->config('michelob_corona_bot_config_general.settings');

    $config->set('api_key', $general['api_key'])
      ->set('google_maps_api_key', $general['google_maps_api_key'])
      ->set('minimum_age', $general['minimum_age'])
      ->set('city_blocked', $general['city_blocked'])
      ->set('limit_codes', $general['limit_codes'])
      ->set('limit_codes_campana', $general['limit_codes_campana'])
      ->set('limit_failed_attempts', $general['limit_failed_attempts'])
      ->set('failed_attempts_block_amount', $general['failed_attempts_block_amount'])
      ->set('failed_attempts_block_unit', $general['failed_attempts_block_unit'])
      ->set('allowed_wins_per_user', $general['allowed_wins_per_user'])
      ->set('cdp_campaign', $form_state->getValue('config_cdp')['campana'])
      ->set('name_cdp', $form_state->getValue('config_cdp')['name_cdp'])
      ->set('pais_cdp', $form_state->getValue('config_cdp')['pais_cdp'])
      ->set('marca_cdp', $form_state->getValue('config_cdp')['marca_cdp'])
      ->set('cdp_link_prod', $form_state->getValue('config_cdp')['link_prod'])
      ->set('bees_api_url', $form_state->getValue('config_bees')['api_url'])
      ->set('bees_client_id', $form_state->getValue('config_bees')['client_id'])
      ->set('bees_client_secret', $form_state->getValue('config_bees')['client_secret'])
      ->set('bees_campaign_id', $form_state->getValue('config_bees')['campaign_id'])
      ->set('bees_promotion_id', $form_state->getValue('config_bees')['promotion_id'])
      ->set('bees_country', $form_state->getValue('config_bees')['country'])
      ->set('participation_threshold', $reto_gran_premio['participation_threshold'])
      ->set('leyendas_nombres', array_values($leyendas_nombres));

    // Configuración de fechas de expiración (vigencia en horas)
    $config->set(
      'redencion_multicanal_oxxo_expiration_hours',
      $redencion_multicanal['oxxo']['expiration_hours'] ?? 24
    );

    $config->set(
      'redencion_multicanal_tada_expiration_hours',
      $redencion_multicanal['tada']['expiration_hours'] ?? 48
    );

    $config->set(
      'redencion_multicanal_modelorama_expiration_hours',
      $redencion_multicanal['modelorama']['expiration_hours'] ?? 72
    );

    $config->save();

    parent::submitForm($form, $form_state);
  }

}
