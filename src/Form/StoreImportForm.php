<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use Drupal\Core\Url;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\Entity\File;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulario para importar tiendas desde CSV o XLSX.
 */
class StoreImportForm extends FormBase {

  /**
   * StoreImportService.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\StoreImportService
   */
  protected $importService;

  /**
   * StoreService.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\StoreService
   */
  protected $storeService;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    $instance = parent::create($container);
    $instance->importService = $container->get('whatsapp_controller_functions_michelob_corona_bot.store_import');
    $instance->storeService = $container->get('whatsapp_controller_functions_michelob_corona_bot.store');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'whatsapp_controller_functions_michelob_corona_bot_store_import_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {

    $form['description'] = [
      '#markup' => '<div class="messages messages--info" style="margin-bottom: 20px;">' .
      '<strong>' . $this->t('Formato del archivo de importación:') . '</strong><br>' .
      $this->t('El archivo debe tener las siguientes columnas:<br>') .
      '<code>store_id, name, channel, address, lat, lng</code><br><br>' .
      '<strong>' . $this->t('Columnas requeridas:') . '</strong><br>' .
      '• <strong>store_id</strong> — Identificador único de la tienda<br>' .
      '• <strong>name</strong> — Nombre de la tienda<br>' .
      '• <strong>channel</strong> — Canal: modelorama u oxxo<br><br>' .
      '<strong>' . $this->t('Columnas opcionales:') . '</strong><br>' .
      '• <strong>address</strong> — Dirección de la tienda<br>' .
      '• <strong>lat</strong> — Latitud (coordenada)<br>' .
      '• <strong>lng</strong> — Longitud (coordenada)<br><br>' .
      '<strong>💡 Nota:</strong> Si un store_id ya existe, se actualizarán sus datos.' .
      '</div>',
    ];

    $form['example'] = [
      '#type' => 'details',
      '#title' => $this->t('Ver ejemplo de archivo CSV'),
      '#open' => FALSE,
    ];

    $form['example']['content'] = [
      '#markup' => '<pre>' .
      'store_id,name,channel,address,lat,lng' . "\n" .
      'MOD001,Modelorama Centro,modelorama,Av. Reforma 123 Col. Centro,19.432608,-99.133209' . "\n" .
      'OXX001,Oxxo Polanco,oxxo,Av. Presidente Masaryk 456,19.433333,-99.192222' . "\n" .
      'MOD002,Modelorama Sur,modelorama,Calz. de Tlalpan 789,19.350000,-99.140000' .
      '</pre>',
    ];

    $form['import_file'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Archivo de importación'),
      '#description' => $this->t('Seleccione un archivo CSV o XLSX con las tiendas a importar. Tamaño máximo: 10 MB.'),
      '#upload_validators' => [
        'file_validate_extensions' => ['csv xlsx'],
        'file_validate_size' => [10 * 1024 * 1024],
      ],
      '#upload_location' => 'temporary://store_imports',
      '#required' => TRUE,
    ];

    $form['mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Modo de importación'),
      '#options' => [
        'add' => $this->t('Agregar/Actualizar (upsert por store_id)'),
        'replace' => $this->t('Reemplazar todas — ADVERTENCIA: Eliminará todas las tiendas existentes'),
      ],
      '#default_value' => 'add',
      '#required' => TRUE,
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Importar Tiendas'),
      '#button_type' => 'primary',
    ];

    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancelar'),
      '#url' => Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.store_list'),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $file_id = $form_state->getValue('import_file');

    if (!empty($file_id) && is_array($file_id)) {
      $file = File::load(reset($file_id));

      if ($file) {
        $file_uri = $file->getFileUri();
        $extension = pathinfo($file->getFilename(), PATHINFO_EXTENSION);

        try {
          if ($extension === 'csv') {
            $rows = $this->importService->parseCsv($file_uri);
          }
          elseif ($extension === 'xlsx') {
            $rows = $this->importService->parseXlsx($file_uri);
          }
          else {
            $form_state->setErrorByName('import_file', $this->t('Formato de archivo no soportado.'));
            return;
          }

          if (empty($rows)) {
            $form_state->setErrorByName('import_file', $this->t('El archivo está vacío o no tiene el formato correcto.'));
            return;
          }

          // Validar columnas requeridas.
          $first_row = reset($rows);
          $has_store_id = isset($first_row['store_id']) || isset($first_row['ID']);
          $has_name = isset($first_row['name']) || isset($first_row['Nombre']);

          if (!$has_store_id || !$has_name) {
            $form_state->setErrorByName('import_file', $this->t('El archivo debe tener al menos las columnas: store_id (o ID) y name (o Nombre).'));
          }

        }
        catch (\Exception $e) {
          $form_state->setErrorByName('import_file', $this->t('Error al leer el archivo: @error', [
            '@error' => $e->getMessage(),
          ]));
        }
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $file_id = $form_state->getValue('import_file');
    $mode = $form_state->getValue('mode');

    if (!empty($file_id) && is_array($file_id)) {
      $file = File::load(reset($file_id));

      if ($file) {
        $file->setPermanent();
        $file->save();

        $file_uri = $file->getFileUri();
        $extension = pathinfo($file->getFilename(), PATHINFO_EXTENSION);

        try {
          if ($extension === 'csv') {
            $rows = $this->importService->parseCsv($file_uri);
          }
          else {
            $rows = $this->importService->parseXlsx($file_uri);
          }

          // Si modo es reemplazar, eliminar todas las tiendas.
          if ($mode === 'replace') {
            $this->storeService->deleteAllStores();
            $this->messenger()->addWarning($this->t('Se eliminaron todas las tiendas existentes.'));
          }

          // Configurar batch.
          $batch = [
            'title' => $this->t('Importando tiendas...'),
            'init_message' => $this->t('Iniciando importación de @count tiendas...', ['@count' => count($rows)]),
            'progress_message' => $this->t('Procesadas @current de @total tiendas.'),
            'error_message' => $this->t('La importación encontró un error.'),
            'operations' => [
              [
                [
                  '\Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\StoreImportService',
                  'batchProcess',
                ],
                [$rows],
              ],
            ],
            'finished' => [
              '\Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\StoreImportService',
              'batchFinished',
            ],
          ];

          batch_set($batch);
          $form_state->setRedirect('whatsapp_controller_functions_michelob_corona_bot.store_list');

        }
        catch (\Exception $e) {
          $this->messenger()->addError($this->t('Error al procesar el archivo: @error', [
            '@error' => $e->getMessage(),
          ]));
        }
      }
    }
  }

}
