<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\Entity\File;
use Drupal\Core\Database\Query\PagerSelectExtender;

/**
 * Formulario para importar códigos desde CSV con procesamiento batch.
 *
 * Formato CSV esperado (una columna, sin encabezado):
 *   codigo1
 *   codigo2
 *   codigo3
 *
 * O con estado de activación (dos columnas separadas por ;):
 *   codigo1;1
 *   codigo2;0
 *
 * Donde la segunda columna indica si el código está activado (1) o no (0).
 * Si se omite, por defecto el código se activa (1).
 */
class UploadCsvCodesForm extends FormBase {

  const TABLE = 'michelob_corona_bot_code';
  const BATCH_SIZE = 500;

  /**
   * {@inheritdoc}
   */
  public function getFormId()
  {
    return 'michelob_corona_bot_upload_csv_batch_codes';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state)
  {
    $database = \Drupal::database();

    // — Estadísticas rápidas —
    $totalCodes = (int) $database->select(self::TABLE, 'c')
      ->countQuery()
      ->execute()
      ->fetchField();

    $usedCodes = (int) $database->select(self::TABLE, 'c')
      ->condition('status', 1)
      ->countQuery()
      ->execute()
      ->fetchField();

    $availableCodes = $totalCodes - $usedCodes;

    $activatedCodes = (int) $database->select(self::TABLE, 'c')
      ->condition('activated', 1)
      ->countQuery()
      ->execute()
      ->fetchField();

    $form['stats'] = [
      '#type' => 'details',
      '#title' => $this->t('📊 Resumen de códigos'),
      '#open' => TRUE,
    ];

    $form['stats']['info'] = [
      '#markup' => '<div style="display:flex;gap:30px;flex-wrap:wrap;margin:10px 0;">'
      . '<div><strong>Total:</strong> ' . number_format($totalCodes) . '</div>'
      . '<div><strong>Disponibles:</strong> ' . number_format($availableCodes) . '</div>'
      . '<div><strong>Usados:</strong> ' . number_format($usedCodes) . '</div>'
      . '<div><strong>Activados:</strong> ' . number_format($activatedCodes) . '</div>'
      . '</div>',
    ];

    // — Formulario de carga —
    $form['upload'] = [
      '#type' => 'details',
      '#title' => $this->t('📁 Importar códigos'),
      '#open' => TRUE,
    ];

    $form['upload']['csvfile'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Archivo CSV'),
      '#description' => $this->t('Un código por línea. Opcionalmente: código;activado (0/1). Máx 64 caracteres por código.'),
      '#upload_validators' => [
        'file_validate_extensions' => ['csv txt'],
        'file_validate_size' => [10 * 1024 * 1024],
      ],
      '#upload_location' => 'public://csv_codes/',
      '#required' => TRUE,
    ];

    $form['upload']['skip_duplicates'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Omitir códigos duplicados (no actualizar existentes)'),
      '#default_value' => TRUE,
    ];

    $form['upload']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Iniciar importación'),
      '#button_type' => 'primary',
    ];

    $module_path = \Drupal::service('extension.list.module')->getPath('whatsapp_controller_functions_michelob_corona_bot');
    $example_url = '/' . $module_path . '/assets/ejemplo_codigos.csv';

    $form['upload']['example'] = [
      '#markup' => '<details style="margin-top:15px;"><summary><strong>📋 Ejemplo de archivo CSV</strong></summary>'
      . '<pre style="background:#f5f5f5;padding:12px;border-radius:6px;margin-top:8px;font-size:13px;">'
      . "ABC123;1\nDEF456;0\nGHI789;1\nJKL012;0\nMNO345;1\n"
      . '</pre>'
      . '<p style="font-size:12px;color:#666;">Sin encabezado. Un código por línea. '
      . 'Segunda columna opcional (separada por ;): 1=activado, 0=desactivado. Por defecto: activado.</p>'
      . '<p><a href="' . $example_url . '" download="ejemplo_codigos.csv" '
      . 'style="display:inline-block;margin-top:5px;padding:6px 14px;background:#0073e6;color:#fff;'
      . 'border-radius:4px;text-decoration:none;font-size:13px;">⬇️ Descargar ejemplo CSV</a></p>'
      . '</details>',
    ];

    // — Tabla de códigos —
    $header = [
      'id' => $this->t('ID'),
      'code' => $this->t('Código'),
      'status' => $this->t('Usado'),
      'activated' => $this->t('Activado'),
      'created_at' => $this->t('Creado'),
      'updated_at' => $this->t('Actualizado'),
    ];

    $query = $database->select(self::TABLE, 'c')
      ->extend(PagerSelectExtender::class)
      ->fields('c')
      ->orderBy('id', 'DESC')
      ->limit(100);

    $results = $query->execute()->fetchAll();

    $rows = [];
    foreach ($results as $row) {
      $rows[] = [
        'id' => $row->id,
        'code' => $row->code,
        'status' => (int) $row->status === 1
          ? '<span style="color:green;">✅ Sí</span>'
          : '<span style="color:red;">❌ No</span>',
        'activated' => (int) $row->activated === 1
          ? '<span style="color:green;">✅ Sí</span>'
          : '<span style="color:red;">❌ No</span>',
        'created_at' => $row->created_at,
        'updated_at' => $row->updated_at,
      ];
    }

    $form['codesdata'] = [
      '#type' => 'details',
      '#title' => $this->t('📄 Tabla de códigos (@total registros)', [
        '@total' => number_format($totalCodes),
      ]),
      '#open' => TRUE,
    ];

    $form['codesdata']['tabledata'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No se encontraron códigos.'),
    ];

    // Permitir HTML en las celdas de la tabla.
    foreach ($form['codesdata']['tabledata']['#rows'] as &$row) {
      foreach ($row as $key => &$cell) {
        if (is_string($cell) && str_contains($cell, '<span')) {
          $cell = ['data' => ['#markup' => $cell]];
        }
      }
    }

    $form['codesdata']['pager'] = [
      '#type' => 'pager',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state)
  {
    $file_id = $form_state->getValue('csvfile')[0] ?? NULL;
    if (!$file_id) {
      $form_state->setErrorByName('csvfile', $this->t('Debe seleccionar un archivo CSV.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state)
  {
    $file_id = $form_state->getValue('csvfile')[0];
    $file = File::load($file_id);

    if (!$file) {
      $this->messenger()->addError($this->t('No se pudo cargar el archivo.'));
      return;
    }

    $file->setPermanent();
    $file->save();

    $file_path = $file->getFileUri();
    $data = file($file_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    if (empty($data)) {
      $this->messenger()->addWarning($this->t('El archivo está vacío.'));
      return;
    }

    $skip_duplicates = (bool) $form_state->getValue('skip_duplicates');
    $chunks = array_chunk($data, self::BATCH_SIZE);

    $batch = [
      'title' => $this->t('Importando códigos...'),
      'operations' => [],
      'init_message' => $this->t('Preparando importación de @count códigos.', [
        '@count' => number_format(count($data)),
      ]),
      'progress_message' => $this->t('Procesando lote @current de @total.'),
      'error_message' => $this->t('Ocurrió un error durante la importación.'),
      'finished' => [static::class, 'batchFinished'],
    ];

    foreach ($chunks as $chunk) {
      $batch['operations'][] = [
        [static::class, 'processBatch'],
        [$chunk, $skip_duplicates],
      ];
    }

    batch_set($batch);
  }

  /**
   * Procesa un lote de códigos.
   */
  public static function processBatch(array $chunk, bool $skip_duplicates, array &$context)
  {
    $database = \Drupal::database();
    $table = 'michelob_corona_bot_code';
    $now = date('Y-m-d H:i:s');

    // Inicializar contadores.
    if (!isset($context['results']['imported'])) {
      $context['results']['imported'] = 0;
      $context['results']['skipped'] = 0;
      $context['results']['errors'] = 0;
      $context['results']['updated'] = 0;
      // Detectar si user_id sigue en la tabla (antes de correr update_8013).
      $context['results']['has_user_id'] = $database->schema()->fieldExists($table, 'user_id');
    }

    $hasUserId = $context['results']['has_user_id'];

    foreach ($chunk as $line) {
      $parts = explode(';', trim($line));
      $code = trim($parts[0] ?? '');
      $activated = isset($parts[1]) ? (int) trim($parts[1]) : 1;

      // Validar código.
      if (empty($code)) {
        $context['results']['errors']++;
        continue;
      }

      if (strlen($code) > 64) {
        $context['results']['errors']++;
        continue;
      }

      // Verificar si ya existe.
      $exists = $database->select($table, 'c')
        ->fields('c', ['id'])
        ->condition('code', $code)
        ->execute()
        ->fetchField();

      if ($exists) {
        if ($skip_duplicates) {
          $context['results']['skipped']++;
          continue;
        }

        // Actualizar si no se omiten duplicados.
        $database->update($table)
          ->fields([
            'activated' => $activated,
            'updated_at' => $now,
          ])
          ->condition('code', $code)
          ->execute();

        $context['results']['updated']++;
        continue;
      }

      // Insertar nuevo código.
      try {
        $fields = [
          'code' => $code,
          'status' => 0,
          'activated' => $activated,
          'created_at' => $now,
          'updated_at' => $now,
        ];

        // Compatibilidad: si user_id sigue en la tabla, enviar 0.
        if ($hasUserId) {
          $fields['user_id'] = 0;
        }

        $database->insert($table)
          ->fields($fields)
          ->execute();

        $context['results']['imported']++;
      }
      catch (\Exception $e) {
        \Drupal::logger('michelob_corona_bot')->error('CSV import: @e', [
          '@e' => $e->getMessage(),
        ]);
        $context['results']['errors']++;
      }
    }
  }

  /**
   * Callback al finalizar la importación.
   */
  public static function batchFinished($success, array $results, array $operations)
  {
    if (!$success) {
      \Drupal::messenger()->addError(t('Ocurrieron errores durante la importación.'));
      return;
    }

    $imported = $results['imported'] ?? 0;
    $skipped = $results['skipped'] ?? 0;
    $updated = $results['updated'] ?? 0;
    $errors = $results['errors'] ?? 0;

    \Drupal::messenger()->addStatus(t('✅ Importación finalizada: @imported nuevos, @updated actualizados, @skipped omitidos, @errors errores.', [
      '@imported' => number_format($imported),
      '@updated' => number_format($updated),
      '@skipped' => number_format($skipped),
      '@errors' => number_format($errors),
    ]));
  }

}
