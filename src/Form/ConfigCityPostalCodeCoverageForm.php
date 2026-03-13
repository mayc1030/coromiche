<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use Drupal\Core\Database\Connection;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulario único de configuración con pestañas.
 */
class ConfigCityPostalCodeCoverageForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  protected $database;
  /**
   * {@inheritdoc}
   */
  protected $messenger;

  public function __construct(Connection $database, MessengerInterface $messenger) {
    $this->database = $database;
    $this->messenger = $messenger;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('database'),
      $container->get('messenger')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'michelob_corona_bot_configuration_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['#prefix'] = '<div id="config-form-wrapper">';
    $form['#suffix'] = '</div>';
    $form['#attached']['library'][] = 'core/drupal.vertical-tabs';

    $form['tabs'] = [
      '#type' => 'vertical_tabs',
      '#default_tab' => 'edit-cities-tab',
    ];

    $form['cities_tab'] = [
      '#type' => 'details',
      '#title' => $this->t('Ciudades'),
      '#group' => 'tabs',
    ];

    $this->buildCitiesSection($form, $form_state);

    $form['postal_codes_tab'] = [
      '#type' => 'details',
      '#title' => $this->t('Códigos Postales'),
      '#group' => 'tabs',
    ];

    $this->buildPostalCodesSection($form, $form_state);

    $form['coverages_tab'] = [
      '#type' => 'details',
      '#title' => $this->t('Coberturas'),
      '#group' => 'tabs',
    ];

    $this->buildCoveragesSection($form, $form_state);

    $form['regions_tab'] = [
      '#type' => 'details',
      '#title' => $this->t('Regiones'),
      '#group' => 'tabs',
    ];

    $this->buildRegionsSection($form, $form_state);

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  protected function buildCitiesSection(array &$form, FormStateInterface $form_state) {
    $form['cities_tab']['cities_intro'] = [
      '#markup' => '<h3>' . $this->t('Agregar Nueva Ciudad') . '</h3>',
    ];

    $form['cities_tab']['new_city_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nombre de la ciudad'),
      '#maxlength' => 150,
      '#size' => 40,
    ];

    $form['cities_tab']['add_city'] = [
      '#type' => 'submit',
      '#value' => $this->t('Agregar Ciudad'),
      '#submit' => ['::addCity'],
      '#ajax' => [
        'callback' => '::ajaxReloadForm',
        'wrapper' => 'config-form-wrapper',
        'effect' => 'fade',
      ],
    ];

    $form['cities_tab']['cities_list'] = [
      '#markup' => '<h3>' . $this->t('Ciudades Existentes') . '</h3>',
    ];

    $cities = $this->database->select('michelob_corona_bot_city', 'c')
      ->fields('c', ['id', 'name'])
      ->orderBy('name', 'ASC')
      ->execute()
      ->fetchAll();

    $form['cities_tab']['cities_table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('ID'),
        $this->t('Nombre'),
        $this->t('Códigos Postales'),
        $this->t('Acciones'),
      ],
      '#empty' => $this->t('No hay ciudades registradas.'),
    ];

    foreach ($cities as $city) {
      $postal_count = $this->database->select('michelob_corona_bot_postal_code', 'pc')
        ->condition('city_id', $city->id)
        ->countQuery()
        ->execute()
        ->fetchField();

      $row_id = 'city_' . $city->id;

      $form['cities_tab']['cities_table'][$row_id] = [
        'id' => ['#plain_text' => $city->id],
        'name' => [
          '#type' => 'textfield',
          '#default_value' => $city->name,
          '#size' => 30,
        ],
        'postal_count' => ['#plain_text' => $postal_count],
        'actions' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['container-inline']],
          'update' => [
            '#type' => 'submit',
            '#value' => $this->t('Actualizar'),
            '#name' => 'update_city_' . $city->id,
            '#limit_validation_errors' => [],
            '#submit' => ['::updateCity'],
            '#ajax' => [
              'callback' => '::ajaxReloadForm',
              'wrapper' => 'config-form-wrapper',
            ],
            '#attributes' => ['class' => ['button--small']],
          ],
          'delete' => [
            '#type' => 'submit',
            '#value' => $this->t('Eliminar'),
            '#name' => 'delete_city_' . $city->id,
            '#limit_validation_errors' => [],
            '#submit' => ['::deleteCity'],
            '#ajax' => [
              'callback' => '::ajaxReloadForm',
              'wrapper' => 'config-form-wrapper',
            ],
            '#attributes' => [
              'class' => ['button--small', 'button--danger'],
              'onclick' => 'return confirm("¿Eliminar ciudad ' . $city->name . '?");',
            ],
          ],
        ],
      ];
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function buildCoveragesSection(array &$form, FormStateInterface $form_state) {
    $form['coverages_tab']['coverages_intro'] = [
      '#markup' => '<h3>' . $this->t('Agregar Nueva Cobertura') . '</h3>',
    ];

    $form['coverages_tab']['new_coverage_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nombre de la Cobertura'),
      '#maxlength' => 100,
      '#size' => 40,
    ];

    $form['coverages_tab']['add_coverage'] = [
      '#type' => 'submit',
      '#value' => $this->t('Agregar Cobertura'),
      '#submit' => ['::addCoverage'],
      '#ajax' => [
        'callback' => '::ajaxReloadForm',
        'wrapper' => 'config-form-wrapper',
        'effect' => 'fade',
      ],
    ];

    $form['coverages_tab']['coverage_list'] = [
      '#markup' => '<h3>' . $this->t('Coberturas Existentes') . '</h3>',
    ];

    // Check if table exists to avoid errors on page load before update hook is run.
    if ($this->database->schema()->tableExists('michelob_corona_bot_coverage')) {
      $coverages = $this->database->select('michelob_corona_bot_coverage', 'cov')
        ->fields('cov', ['id', 'name'])
        ->orderBy('name', 'ASC')
        ->execute()
        ->fetchAll();
    }
    else {
      $coverages = [];
    }

    $form['coverages_tab']['coverage_table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('ID'),
        $this->t('Nombre'),
        $this->t('Acciones'),
      ],
      '#empty' => $this->t('No hay coberturas registradas.'),
    ];

    foreach ($coverages as $coverage) {
      $row_id = 'coverage_' . $coverage->id;

      $form['coverages_tab']['coverage_table'][$row_id] = [
        'id' => ['#plain_text' => $coverage->id],
        'name' => [
          '#type' => 'textfield',
          '#default_value' => $coverage->name,
          '#size' => 30,
        ],
        'actions' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['container-inline']],
          'update' => [
            '#type' => 'submit',
            '#value' => $this->t('Actualizar'),
            '#name' => 'update_coverage_' . $coverage->id,
            '#limit_validation_errors' => [],
            '#submit' => ['::updateCoverage'],
            '#ajax' => [
              'callback' => '::ajaxReloadForm',
              'wrapper' => 'config-form-wrapper',
            ],
            '#attributes' => ['class' => ['button--small']],
          ],
          'delete' => [
            '#type' => 'submit',
            '#value' => $this->t('Eliminar'),
            '#name' => 'delete_coverage_' . $coverage->id,
            '#limit_validation_errors' => [],
            '#submit' => ['::deleteCoverage'],
            '#ajax' => [
              'callback' => '::ajaxReloadForm',
              'wrapper' => 'config-form-wrapper',
            ],
            '#attributes' => [
              'class' => ['button--small', 'button--danger'],
              'onclick' => 'return confirm("¿Eliminar cobertura ' . $coverage->name . '?");',
            ],
          ],
        ],
      ];
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function buildPostalCodesSection(array &$form, FormStateInterface $form_state) {
    $form['postal_codes_tab']['postal_intro'] = [
      '#markup' => '<h3>' . $this->t('Agregar Nuevo Código Postal') . '</h3>',
    ];

    $cities = $this->database->select('michelob_corona_bot_city', 'c')
      ->fields('c', ['id', 'name'])
      ->orderBy('name', 'ASC')
      ->execute()
      ->fetchAll();

    $city_options = ['' => $this->t('- Seleccione -')];
    foreach ($cities as $city) {
      $city_options[$city->id] = $city->name;
    }

    $form['postal_codes_tab']['new_postal_code'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Código Postal'),
      '#maxlength' => 20,
      '#size' => 20,
    ];

    $form['postal_codes_tab']['new_postal_city'] = [
      '#type' => 'select',
      '#title' => $this->t('Ciudad'),
      '#options' => $city_options,
    ];

    $coverage_options = [];
    if ($this->database->schema()->tableExists('michelob_corona_bot_coverage')) {
      $coverages = $this->database->select('michelob_corona_bot_coverage', 'cov')
        ->fields('cov', ['id', 'name'])
        ->orderBy('name', 'ASC')
        ->execute()
        ->fetchAll();
      foreach ($coverages as $coverage) {
        $coverage_options[$coverage->id] = $coverage->name;
      }
    }

    $form['postal_codes_tab']['new_postal_coverages'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Coberturas soportadas'),
      '#options' => $coverage_options,
    ];

    $region_options = [];
    if ($this->database->schema()->tableExists('michelob_corona_bot_region')) {
      $regions = $this->database->select('michelob_corona_bot_region', 'r')
        ->fields('r', ['id', 'name'])
        ->orderBy('name', 'ASC')
        ->execute()
        ->fetchAll();
      foreach ($regions as $region) {
        $region_options[$region->id] = $region->name;
      }
    }

    $form['postal_codes_tab']['new_postal_regions'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Regiones'),
      '#options' => $region_options,
    ];

    $form['postal_codes_tab']['add_postal'] = [
      '#type' => 'submit',
      '#value' => $this->t('Agregar Código Postal'),
      '#submit' => ['::addPostalCode'],
      '#ajax' => [
        'callback' => '::ajaxReloadForm',
        'wrapper' => 'config-form-wrapper',
      ],
    ];

    $form['postal_codes_tab']['postal_list'] = [
      '#markup' => '<h3>' . $this->t('Códigos Postales Existentes') . '</h3>',
    ];

    $query = $this->database->select('michelob_corona_bot_postal_code', 'pc')
      ->fields('pc', ['id', 'postal_code', 'city_id'])
      ->orderBy('postal_code', 'ASC');
    $query->leftJoin('michelob_corona_bot_city', 'c', 'pc.city_id = c.id');
    $query->addField('c', 'name', 'city_name');
    $postal_codes = $query->execute()->fetchAll();

    $form['postal_codes_tab']['postal_table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('ID'),
        $this->t('Código Postales'),
        $this->t('Ciudad'),
        $this->t('Coberturas'),
        $this->t('Regiones'),
        $this->t('Acciones'),
      ],
      '#empty' => $this->t('No hay códigos postales registrados.'),
    ];

    foreach ($postal_codes as $postal) {
      $row_id = 'postal_' . $postal->id;

      $form['postal_codes_tab']['postal_table'][$row_id] = [
        'id' => ['#plain_text' => $postal->id],
        'postal_code' => [
          '#type' => 'textfield',
          '#default_value' => $postal->postal_code,
          '#size' => 15,
        ],
        'city_id' => [
          '#type' => 'select',
          '#default_value' => $postal->city_id,
          '#options' => $city_options,
        ],
        'coverages' => [
          '#type' => 'checkboxes',
          '#options' => $coverage_options,
          '#default_value' => $this->getPostalCodeCoverages($postal->id),
        ],
        'regions' => [
          '#type' => 'checkboxes',
          '#options' => $region_options,
          '#default_value' => $this->getPostalCodeRegions($postal->id),
        ],
        'actions' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['container-inline']],
          'update' => [
            '#type' => 'submit',
            '#value' => $this->t('Actualizar'),
            '#name' => 'update_postal_' . $postal->id,
            '#limit_validation_errors' => [],
            '#submit' => ['::updatePostalCode'],
            '#ajax' => [
              'callback' => '::ajaxReloadForm',
              'wrapper' => 'config-form-wrapper',
            ],
            '#attributes' => ['class' => ['button--small']],
          ],
          'delete' => [
            '#type' => 'submit',
            '#value' => $this->t('Eliminar'),
            '#name' => 'delete_postal_' . $postal->id,
            '#limit_validation_errors' => [],
            '#submit' => ['::deletePostalCode'],
            '#ajax' => [
              'callback' => '::ajaxReloadForm',
              'wrapper' => 'config-form-wrapper',
            ],
            '#attributes' => [
              'class' => ['button--small', 'button--danger'],
              'onclick' => 'return confirm("¿Eliminar código postal ' . $postal->postal_code . '?");',
            ],
          ],
        ],
      ];
    }
  }

  /**
   * Helper to get selected coverages.
   */
  protected function getPostalCodeCoverages($postal_code_id) {
    if (!$this->database->schema()->tableExists('michelob_corona_bot_postal_code_coverage')) {
      return [];
    }

    return $this->database->select('michelob_corona_bot_postal_code_coverage', 'pcc')
      ->fields('pcc', ['coverage_id'])
      ->condition('postal_code_id', $postal_code_id)
      ->execute()
      ->fetchCol();
  }

  /**
   * Helper to get selected regions for a postal code.
   */
  protected function getPostalCodeRegions($postal_code_id) {
    if (!$this->database->schema()->tableExists('michelob_corona_bot_postal_code_region')) {
      return [];
    }

    return $this->database->select('michelob_corona_bot_postal_code_region', 'pcr')
      ->fields('pcr', ['region_id'])
      ->condition('postal_code_id', $postal_code_id)
      ->execute()
      ->fetchCol();
  }

  /**
   * {@inheritdoc}
   */
  public function addCity(array &$form, FormStateInterface $form_state) {
    $name = trim($form_state->getValue('new_city_name'));

    if (empty($name)) {
      $this->messenger->addError($this->t('El nombre de la ciudad es requerido.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    $exists = $this->database->select('michelob_corona_bot_city', 'c')
      ->fields('c', ['id'])
      ->condition('name', $name)
      ->execute()
      ->fetchField();

    if ($exists) {
      $this->messenger->addError($this->t('Ya existe una ciudad con este nombre.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    try {
      $this->database->insert('michelob_corona_bot_city')
        ->fields(['name' => $name])
        ->execute();

      $this->messenger->addStatus($this->t('Ciudad "@name" creada exitosamente.', ['@name' => $name]));
      $form_state->setValue('new_city_name', '');
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function updateCity(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();
    $id = str_replace('update_city_', '', $triggering_element['#name']);

    // Obtener el valor completo del input para este campo específico.
    $input = $form_state->getUserInput();

    if (!isset($input['cities_table']['city_' . $id]['name'])) {
      $this->messenger->addError($this->t('Error al obtener el valor del campo.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    $name = trim($input['cities_table']['city_' . $id]['name']);

    if (empty($name)) {
      $this->messenger->addError($this->t('El nombre es requerido.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    try {
      $this->database->update('michelob_corona_bot_city')
        ->fields(['name' => $name])
        ->condition('id', $id)
        ->execute();

      $this->messenger->addStatus($this->t('Ciudad actualizada.'));
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function deleteCity(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();
    $id = str_replace('delete_city_', '', $triggering_element['#name']);

    try {
      $this->database->delete('michelob_corona_bot_postal_code')
        ->condition('city_id', $id)
        ->execute();

      $this->database->delete('michelob_corona_bot_city')
        ->condition('id', $id)
        ->execute();

      $this->messenger->addStatus($this->t('Ciudad eliminada.'));
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function addPostalCode(array &$form, FormStateInterface $form_state) {
    $postal_code = trim($form_state->getValue('new_postal_code'));
    $city_id = $form_state->getValue('new_postal_city');

    if (empty($postal_code)) {
      $this->messenger->addError($this->t('El código postal es requerido.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    if (empty($city_id)) {
      $this->messenger->addError($this->t('Debe seleccionar una ciudad.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    $exists = $this->database->select('michelob_corona_bot_postal_code', 'pc')
      ->fields('pc', ['id'])
      ->condition('postal_code', $postal_code)
      ->execute()
      ->fetchField();

    if ($exists) {
      $this->messenger->addError($this->t('Ya existe este código postal.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    try {
      $postal_id = $this->database->insert('michelob_corona_bot_postal_code')
        ->fields(['postal_code' => $postal_code, 'city_id' => $city_id])
        ->execute();

      $coverages = array_filter($form_state->getValue('new_postal_coverages'));
      if (!empty($coverages)) {
        foreach ($coverages as $coverage_id) {
          $this->database->insert('michelob_corona_bot_postal_code_coverage')
            ->fields([
              'postal_code_id' => $postal_id,
              'coverage_id' => $coverage_id,
            ])
            ->execute();
        }
      }

      $regions = array_filter($form_state->getValue('new_postal_regions') ?: []);
      if (!empty($regions)) {
        foreach ($regions as $region_id) {
          $this->database->insert('michelob_corona_bot_postal_code_region')
            ->fields([
              'postal_code_id' => $postal_id,
              'region_id' => $region_id,
            ])
            ->execute();
        }
      }

      $this->messenger->addStatus($this->t('Código postal creado.'));
      $form_state->setValue('new_postal_code', '');
      $form_state->setValue('new_postal_city', '');
      $form_state->setValue('new_postal_coverages', []);
      $form_state->setValue('new_postal_regions', []);
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function updatePostalCode(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();
    $id = str_replace('update_postal_', '', $triggering_element['#name']);

    // Obtener el valor del input del usuario.
    $input = $form_state->getUserInput();

    if (!isset($input['postal_table']['postal_' . $id])) {
      $this->messenger->addError($this->t('Error al obtener los valores.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    $row_data = $input['postal_table']['postal_' . $id];

    $postal_code = trim($row_data['postal_code']);
    $city_id = $row_data['city_id'];
    $coverages = isset($row_data['coverages']) ? array_filter($row_data['coverages']) : [];

    try {
      $this->database->update('michelob_corona_bot_postal_code')
        ->fields(['postal_code' => $postal_code, 'city_id' => $city_id])
        ->condition('id', $id)
        ->execute();

      $this->database->delete('michelob_corona_bot_postal_code_coverage')
        ->condition('postal_code_id', $id)
        ->execute();

      if (!empty($coverages)) {
        foreach ($coverages as $coverage_id) {
          $this->database->insert('michelob_corona_bot_postal_code_coverage')
            ->fields([
              'postal_code_id' => $id,
              'coverage_id' => $coverage_id,
            ])
            ->execute();
        }
      }

      // Update regions.
      $this->database->delete('michelob_corona_bot_postal_code_region')
        ->condition('postal_code_id', $id)
        ->execute();

      $regions = isset($row_data['regions']) ? array_filter($row_data['regions']) : [];
      if (!empty($regions)) {
        foreach ($regions as $region_id) {
          $this->database->insert('michelob_corona_bot_postal_code_region')
            ->fields([
              'postal_code_id' => $id,
              'region_id' => $region_id,
            ])
            ->execute();
        }
      }

      $this->messenger->addStatus($this->t('Código postal actualizado.'));
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function deletePostalCode(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();
    $id = str_replace('delete_postal_', '', $triggering_element['#name']);

    try {
      $this->database->delete('michelob_corona_bot_postal_code_coverage')
        ->condition('postal_code_id', $id)
        ->execute();

      $this->database->delete('michelob_corona_bot_postal_code_region')
        ->condition('postal_code_id', $id)
        ->execute();

      $this->database->delete('michelob_corona_bot_postal_code')
        ->condition('id', $id)
        ->execute();

      $this->messenger->addStatus($this->t('Código postal eliminado.'));
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function addCoverage(array &$form, FormStateInterface $form_state) {
    $name = trim($form_state->getValue('new_coverage_name'));

    if (empty($name)) {
      $this->messenger->addError($this->t('El nombre es requerido.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    $exists = $this->database->select('michelob_corona_bot_coverage', 'cov')
      ->fields('cov', ['id'])
      ->condition('name', $name)
      ->execute()
      ->fetchField();

    if ($exists) {
      $this->messenger->addError($this->t('Ya existe esta cobertura.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    try {
      $this->database->insert('michelob_corona_bot_coverage')
        ->fields(['name' => $name])
        ->execute();

      $this->messenger->addStatus($this->t('Cobertura creada.'));
      $form_state->setValue('new_coverage_name', '');
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function updateCoverage(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();
    $id = str_replace('update_coverage_', '', $triggering_element['#name']);

    $input = $form_state->getUserInput();

    if (!isset($input['coverage_table']['coverage_' . $id]['name'])) {
      $this->messenger->addError($this->t('Error al obtener el valor del campo.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    $name = trim($input['coverage_table']['coverage_' . $id]['name']);

    if (empty($name)) {
      $this->messenger->addError($this->t('El nombre es requerido.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    try {
      $this->database->update('michelob_corona_bot_coverage')
        ->fields(['name' => $name])
        ->condition('id', $id)
        ->execute();

      $this->messenger->addStatus($this->t('Cobertura actualizada.'));
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function deleteCoverage(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();
    $id = str_replace('delete_coverage_', '', $triggering_element['#name']);

    try {
      $this->database->delete('michelob_corona_bot_postal_code_coverage')
        ->condition('coverage_id', $id)
        ->execute();

      $this->database->delete('michelob_corona_bot_coverage')
        ->condition('id', $id)
        ->execute();

      $this->messenger->addStatus($this->t('Cobertura eliminada.'));
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function ajaxReloadForm(array &$form, FormStateInterface $form_state) {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {

  }

  /**
   * Build the Regiones section.
   */
  protected function buildRegionsSection(array &$form, FormStateInterface $form_state) {
    $form['regions_tab']['regions_intro'] = [
      '#markup' => '<h3>' . $this->t('Agregar Nueva Región') . '</h3>',
    ];

    $form['regions_tab']['new_region_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nombre de la Región'),
      '#maxlength' => 100,
      '#size' => 40,
    ];

    $form['regions_tab']['add_region'] = [
      '#type' => 'submit',
      '#value' => $this->t('Agregar Región'),
      '#submit' => ['::addRegion'],
      '#limit_validation_errors' => [],
      '#ajax' => [
        'callback' => '::ajaxReloadForm',
        'wrapper' => 'config-form-wrapper',
        'effect' => 'fade',
      ],
    ];

    $form['regions_tab']['region_list'] = [
      '#markup' => '<h3>' . $this->t('Regiones Existentes') . '</h3>',
    ];

    if ($this->database->schema()->tableExists('michelob_corona_bot_region')) {
      $regions = $this->database->select('michelob_corona_bot_region', 'r')
        ->fields('r', ['id', 'name'])
        ->orderBy('name', 'ASC')
        ->execute()
        ->fetchAll();
    }
    else {
      $regions = [];
    }

    $form['regions_tab']['region_table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('ID'),
        $this->t('Nombre'),
        $this->t('Acciones'),
      ],
      '#empty' => $this->t('No hay regiones registradas.'),
    ];

    foreach ($regions as $region) {
      $row_id = 'region_' . $region->id;

      $form['regions_tab']['region_table'][$row_id] = [
        'id' => ['#plain_text' => $region->id],
        'name' => [
          '#type' => 'textfield',
          '#default_value' => $region->name,
          '#size' => 30,
        ],
        'actions' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['container-inline']],
          'update' => [
            '#type' => 'submit',
            '#value' => $this->t('Actualizar'),
            '#name' => 'update_region_' . $region->id,
            '#limit_validation_errors' => [],
            '#submit' => ['::updateRegion'],
            '#ajax' => [
              'callback' => '::ajaxReloadForm',
              'wrapper' => 'config-form-wrapper',
            ],
            '#attributes' => ['class' => ['button--small']],
          ],
          'delete' => [
            '#type' => 'submit',
            '#value' => $this->t('Eliminar'),
            '#name' => 'delete_region_' . $region->id,
            '#limit_validation_errors' => [],
            '#submit' => ['::deleteRegion'],
            '#ajax' => [
              'callback' => '::ajaxReloadForm',
              'wrapper' => 'config-form-wrapper',
            ],
            '#attributes' => [
              'class' => ['button--small', 'button--danger'],
              'onclick' => 'return confirm("¿Eliminar región ' . $region->name . '?");',
            ],
          ],
        ],
      ];
    }
  }

  /**
   * Submit handler to add a new region.
   */
  public function addRegion(array &$form, FormStateInterface $form_state) {
    $input = $form_state->getUserInput();
    $name = trim($input['new_region_name'] ?? '');

    if (empty($name)) {
      $this->messenger->addError($this->t('El nombre es requerido.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    if (!$this->database->schema()->tableExists('michelob_corona_bot_region')) {
      $this->messenger->addError($this->t('La tabla de regiones no existe. Ejecute drush updb -y.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    $exists = $this->database->select('michelob_corona_bot_region', 'r')
      ->fields('r', ['id'])
      ->condition('name', $name)
      ->execute()
      ->fetchField();

    if ($exists) {
      $this->messenger->addError($this->t('Ya existe esta región.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    try {
      $this->database->insert('michelob_corona_bot_region')
        ->fields(['name' => $name])
        ->execute();

      $this->messenger->addStatus($this->t('Región creada.'));
      $form_state->setValue('new_region_name', '');
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * Submit handler to update a region.
   */
  public function updateRegion(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();
    $id = str_replace('update_region_', '', $triggering_element['#name']);

    $input = $form_state->getUserInput();

    if (!isset($input['region_table']['region_' . $id]['name'])) {
      $this->messenger->addError($this->t('Error al obtener el valor del campo.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    $name = trim($input['region_table']['region_' . $id]['name']);

    if (empty($name)) {
      $this->messenger->addError($this->t('El nombre es requerido.'));
      $form_state->setRebuild(TRUE);
      return;
    }

    try {
      $this->database->update('michelob_corona_bot_region')
        ->fields(['name' => $name])
        ->condition('id', $id)
        ->execute();

      $this->messenger->addStatus($this->t('Región actualizada.'));
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * Submit handler to delete a region.
   */
  public function deleteRegion(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();
    $id = str_replace('delete_region_', '', $triggering_element['#name']);

    try {
      $this->database->delete('michelob_corona_bot_postal_code_region')
        ->condition('region_id', $id)
        ->execute();

      $this->database->delete('michelob_corona_bot_region')
        ->condition('id', $id)
        ->execute();

      $this->messenger->addStatus($this->t('Región eliminada.'));
      $form_state->setRebuild(TRUE);
    }
    catch (\Exception $e) {
      $this->messenger->addError($this->t('Error: @message', ['@message' => $e->getMessage()]));
      $form_state->setRebuild(TRUE);
    }
  }

}
