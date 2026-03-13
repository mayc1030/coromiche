<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\Core\Link;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\file\Entity\File;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulario para listar, filtrar e importar tiendas.
 */
class StoreListForm extends FormBase {

  /**
   * StoreService.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\StoreService
   */
  protected $storeService;

  /**
   * StoreImportService.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\StoreImportService
   */
  protected $importService;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    $instance = parent::create($container);
    $instance->storeService = $container->get('whatsapp_controller_functions_michelob_corona_bot.store');
    $instance->importService = $container->get('whatsapp_controller_functions_michelob_corona_bot.store_import');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'whatsapp_controller_functions_michelob_corona_bot_store_list_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $database = \Drupal::database();

    // Botón para agregar nueva tienda.
    $form['add_store'] = [
      '#type' => 'link',
      '#title' => $this->t('+ Agregar Nueva Tienda'),
      '#url' => Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.store_add'),
      '#attributes' => [
        'class' => ['button', 'button--primary', 'button--action'],
      ],
    ];

    // ─── 📊 Resumen ────────────────────────────────────────────────────
    $totalStores = $this->storeService->countStores();
    $totalModelorama = $this->storeService->countStores('modelorama');
    $totalOxxo = $this->storeService->countStores('oxxo');

    $form['stats'] = [
      '#type' => 'details',
      '#title' => $this->t('📊 Resumen de tiendas'),
      '#open' => TRUE,
    ];

    $form['stats']['info'] = [
      '#markup' => '<div style="display:flex;gap:30px;flex-wrap:wrap;margin:10px 0;">'
      . '<div><strong>Total:</strong> ' . number_format($totalStores) . '</div>'
      . '<div>🏪 <strong>Modelorama:</strong> ' . number_format($totalModelorama) . '</div>'
      . '<div>🏬 <strong>Oxxo:</strong> ' . number_format($totalOxxo) . '</div>'
      . '</div>',
    ];

    // ─── 📁 Importar tiendas ────────────────────────────────────────────
    $form['import'] = [
      '#type' => 'details',
      '#title' => $this->t('📁 Importar tiendas'),
      '#open' => FALSE,
    ];

    $form['import']['import_file'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Archivo CSV o XLSX'),
      '#description' => $this->t('Columnas: store_id, name, channel, address, lat, lng. Si un store_id ya existe, se actualizan sus datos.'),
      '#upload_validators' => [
        'file_validate_extensions' => ['csv xlsx'],
        'file_validate_size' => [10 * 1024 * 1024],
      ],
      '#upload_location' => 'temporary://store_imports',
    ];

    $form['import']['import_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Modo de importación'),
      '#options' => [
        'add' => $this->t('Agregar/Actualizar (upsert por store_id)'),
        'replace' => $this->t('Reemplazar todas — ⚠️ Elimina todas las tiendas existentes'),
      ],
      '#default_value' => 'add',
    ];

    $form['import']['import_submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Iniciar importación'),
      '#name' => 'import',
      '#button_type' => 'primary',
    ];

    $module_path = \Drupal::service('extension.list.module')->getPath('whatsapp_controller_functions_michelob_corona_bot');
    $example_url = '/' . $module_path . '/assets/ejemplo_tiendas.csv';

    $form['import']['example'] = [
      '#markup' => '<details style="margin-top:15px;"><summary><strong>📋 Ejemplo de archivo CSV</strong></summary>'
      . '<pre style="background:#f5f5f5;padding:12px;border-radius:6px;margin-top:8px;font-size:13px;">'
      . "store_id,name,channel,address,lat,lng\n"
      . "MOD001,Modelorama Centro,modelorama,Av. Reforma 234 Col. Centro CDMX,19.427050,-99.167480\n"
      . "OXX001,Oxxo Condesa,oxxo,Av. Tamaulipas 78 Col. Condesa CDMX,19.412340,-99.174560\n"
      . "MOD002,Modelorama Polanco,modelorama,Av. Masaryk 123 Col. Polanco CDMX,19.433280,-99.192420\n"
      . '</pre>'
      . '<p style="font-size:12px;color:#666;">Columnas requeridas: <strong>store_id</strong>, <strong>name</strong>, <strong>channel</strong> (modelorama/oxxo). '
      . 'Opcionales: address, lat, lng.</p>'
      . '<p><a href="' . $example_url . '" download="ejemplo_tiendas.csv" '
      . 'style="display:inline-block;margin-top:5px;padding:6px 14px;background:#0073e6;color:#fff;'
      . 'border-radius:4px;text-decoration:none;font-size:13px;">⬇️ Descargar ejemplo CSV</a></p>'
      . '</details>',
    ];

    // ─── 🔍 Filtros ─────────────────────────────────────────────────────
    $form['filters'] = [
      '#type' => 'details',
      '#title' => $this->t('🔍 Filtros'),
      '#open' => TRUE,
    ];

    $form['filters']['channel_filter'] = [
      '#type' => 'select',
      '#title' => $this->t('Canal'),
      '#options' => [
        'all' => $this->t('-- Todos --'),
        'modelorama' => 'Modelorama',
        'oxxo' => 'Oxxo',
      ],
      '#default_value' => $form_state->getValue('channel_filter', 'all'),
    ];

    $form['filters']['search_filter'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Buscar por nombre, ID o dirección'),
      '#default_value' => $form_state->getValue('search_filter', ''),
      '#size' => 40,
    ];

    $form['filters']['filter_submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Filtrar'),
      '#name' => 'filter',
    ];

    $form['filters']['reset_submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Limpiar Filtros'),
      '#name' => 'reset',
    ];

    $form['filters']['export_csv'] = [
      '#type' => 'submit',
      '#value' => $this->t('📥 Exportar CSV'),
      '#name' => 'export_csv',
      '#attributes' => ['class' => ['button', 'button--action']],
    ];

    $form['filters']['export_xlsx'] = [
      '#type' => 'submit',
      '#value' => $this->t('📊 Exportar XLSX'),
      '#name' => 'export_xlsx',
      '#attributes' => ['class' => ['button', 'button--action']],
    ];

    $form['filters']['delete_all'] = [
      '#type' => 'link',
      '#title' => $this->t('🗑️ Eliminar Todas'),
      '#url' => Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.store_delete_all'),
      '#attributes' => [
        'class' => ['button', 'button--danger'],
        'style' => 'margin-left: 10px;',
      ],
    ];

    // ─── 📄 Tabla de tiendas ─────────────────────────────────────────────
    $form['storesdata'] = [
      '#type' => 'details',
      '#title' => $this->t('📄 Tabla de tiendas (@total registros)', [
        '@total' => number_format($totalStores),
      ]),
      '#open' => TRUE,
    ];

    $header = [
      'store_id' => $this->t('ID Tienda'),
      'name' => $this->t('Nombre'),
      'channel' => $this->t('Canal'),
      'address' => $this->t('Dirección'),
      'lat' => $this->t('Latitud'),
      'lng' => $this->t('Longitud'),
      'operations' => $this->t('Acciones'),
    ];

    // Build query with pager.
    $query = $database->select('michelob_corona_bot_stores', 's')
      ->extend(PagerSelectExtender::class)
      ->fields('s')
      ->orderBy('name', 'ASC')
      ->limit(50);

    // Apply channel filter.
    $channel_filter = $form_state->getValue('channel_filter', 'all');
    if ($channel_filter !== 'all') {
      $query->condition('channel', $channel_filter);
    }

    // Apply search filter.
    $search_filter = trim($form_state->getValue('search_filter', ''));
    if (!empty($search_filter)) {
      $or = $query->orConditionGroup()
        ->condition('name', '%' . $database->escapeLike($search_filter) . '%', 'LIKE')
        ->condition('store_id', '%' . $database->escapeLike($search_filter) . '%', 'LIKE')
        ->condition('address', '%' . $database->escapeLike($search_filter) . '%', 'LIKE');
      $query->condition($or);
    }

    $results = $query->execute()->fetchAll();

    $rows = [];
    foreach ($results as $store) {
      // Editar link.
      $edit_url = Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.store_edit', ['store_id' => $store->store_id]);
      $edit_link = Link::fromTextAndUrl($this->t('Editar'), $edit_url)->toString();

      // Eliminar link (con confirmación via ConfirmFormBase).
      $delete_url = Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.store_delete', ['store_id' => $store->store_id]);
      $delete_link_build = [
        '#type' => 'link',
        '#title' => $this->t('Eliminar'),
        '#url' => $delete_url,
        '#attributes' => [
          'class' => ['button', 'button--small', 'button--danger'],
          'style' => 'margin-left: 10px; color: white; background-color: #e3342f;',
        ],
      ];
      $delete_link = \Drupal::service('renderer')->render($delete_link_build);

      $operations = $edit_link . ' ' . $delete_link;

      $channel_markup = $store->channel === 'modelorama'
        ? '<span style="color: #1565c0; font-weight: bold;">🏪 Modelorama</span>'
        : '<span style="color: #e65100; font-weight: bold;">🏬 Oxxo</span>';

      $rows[] = [
        'store_id' => $store->store_id,
        'name' => $store->name,
        'channel' => ['data' => ['#markup' => $channel_markup]],
        'address' => mb_strimwidth($store->address ?? '', 0, 60, '...'),
        'lat' => number_format($store->lat, 6),
        'lng' => number_format($store->lng, 6),
        'operations' => [
          'data' => [
            '#markup' => $operations,
          ],
        ],
      ];
    }

    $form['storesdata']['stores_table'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No hay tiendas registradas.'),
    ];

    $form['storesdata']['pager'] = [
      '#type' => 'pager',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $trigger = $form_state->getTriggeringElement();

    if ($trigger['#name'] === 'filter') {
      $this->messenger()->addStatus($this->t('Filtros aplicados.'));
      $form_state->setRebuild();
    }
    elseif ($trigger['#name'] === 'reset') {
      $form_state->setValue('channel_filter', 'all');
      $form_state->setValue('search_filter', '');
      $this->messenger()->addStatus($this->t('Filtros limpiados.'));
      $form_state->setRebuild();
    }
    elseif ($trigger['#name'] === 'export_csv') {
      $this->exportToCsv($form_state);
    }
    elseif ($trigger['#name'] === 'export_xlsx') {
      $this->exportToXlsx($form_state);
    }
    elseif ($trigger['#name'] === 'import') {
      $this->handleImport($form, $form_state);
    }
  }

  /**
   * Handle import submission.
   */
  protected function handleImport(array &$form, FormStateInterface $form_state) {
    $file_id = $form_state->getValue('import_file');
    $mode = $form_state->getValue('import_mode');

    if (empty($file_id) || !is_array($file_id)) {
      $this->messenger()->addError($this->t('Debe seleccionar un archivo.'));
      $form_state->setRebuild();
      return;
    }

    $file = File::load(reset($file_id));
    if (!$file) {
      $this->messenger()->addError($this->t('No se pudo cargar el archivo.'));
      $form_state->setRebuild();
      return;
    }

    $file->setPermanent();
    $file->save();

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
        $this->messenger()->addError($this->t('Formato no soportado.'));
        $form_state->setRebuild();
        return;
      }

      if (empty($rows)) {
        $this->messenger()->addError($this->t('El archivo está vacío o tiene formato incorrecto.'));
        $form_state->setRebuild();
        return;
      }

      // Validar columnas mínimas.
      $first_row = reset($rows);
      $has_id = isset($first_row['store_id']) || isset($first_row['ID']);
      $has_name = isset($first_row['name']) || isset($first_row['Nombre']);
      if (!$has_id || !$has_name) {
        $this->messenger()->addError($this->t('El archivo debe tener al menos las columnas: store_id y name.'));
        $form_state->setRebuild();
        return;
      }

      if ($mode === 'replace') {
        $this->storeService->deleteAllStores();
        $this->messenger()->addWarning($this->t('Se eliminaron todas las tiendas existentes.'));
      }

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
      $this->messenger()->addError($this->t('Error al procesar: @error', [
        '@error' => $e->getMessage(),
      ]));
      $form_state->setRebuild();
    }
  }

  /**
   * Get filtered stores for export.
   */
  protected function getFilteredStores(FormStateInterface $form_state) {
    $stores = $this->storeService->getAllStores();

    $channel_filter = $form_state->getValue('channel_filter', 'all');
    if ($channel_filter !== 'all') {
      $stores = array_filter($stores, function ($s) use ($channel_filter) {
        return $s->channel === $channel_filter;
      });
    }

    $search_filter = trim($form_state->getValue('search_filter', ''));
    if (!empty($search_filter)) {
      $search_lower = mb_strtolower($search_filter);
      $stores = array_filter($stores, function ($s) use ($search_lower) {
        return str_contains(mb_strtolower($s->name), $search_lower)
          || str_contains(mb_strtolower($s->store_id), $search_lower);
      });
    }

    return $stores;
  }

  /**
   * Export filtered stores to CSV.
   */
  protected function exportToCsv(FormStateInterface $form_state) {
    $stores = $this->getFilteredStores($form_state);
    $filename = 'tiendas_' . date('Y-m-d_H-i-s') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    fputcsv($output, ['store_id', 'name', 'channel', 'address', 'lat', 'lng']);

    foreach ($stores as $store) {
      fputcsv($output, [
        $store->store_id,
        $store->name,
        $store->channel,
        $store->address ?? '',
        $store->lat,
        $store->lng,
      ]);
    }

    fclose($output);
    exit();
  }

  /**
   * Export filtered stores to XLSX.
   */
  protected function exportToXlsx(FormStateInterface $form_state) {
    $stores = $this->getFilteredStores($form_state);

    if (!class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
      $this->messenger()->addError($this->t('PhpSpreadsheet no está instalado. Use exportación CSV.'));
      $form_state->setRebuild();
      return;
    }

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Tiendas');

    $headers = ['store_id', 'name', 'channel', 'address', 'lat', 'lng'];
    $col = 'A';
    foreach ($headers as $header) {
      $sheet->setCellValue($col . '1', $header);
      $sheet->getStyle($col . '1')->getFont()->setBold(TRUE);
      $sheet->getStyle($col . '1')->getFill()
        ->setFillType(Fill::FILL_SOLID)
        ->getStartColor()->setARGB('FFE0E0E0');
      $col++;
    }

    $row = 2;
    foreach ($stores as $store) {
      $sheet->setCellValue('A' . $row, $store->store_id);
      $sheet->setCellValue('B' . $row, $store->name);
      $sheet->setCellValue('C' . $row, $store->channel);
      $sheet->setCellValue('D' . $row, $store->address ?? '');
      $sheet->setCellValue('E' . $row, $store->lat);
      $sheet->setCellValue('F' . $row, $store->lng);
      $row++;
    }

    foreach (range('A', 'F') as $col) {
      $sheet->getColumnDimension($col)->setAutoSize(TRUE);
    }

    $filename = 'tiendas_' . date('Y-m-d_H-i-s') . '.xlsx';

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit();
  }

}
