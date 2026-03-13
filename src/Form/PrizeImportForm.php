<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use Drupal\Core\Url;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\Entity\File;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulario para importar premios desde CSV o XLSX.
 */
class PrizeImportForm extends FormBase {

  /**
   * PrizeImportService.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\PrizeImportService
   */
  protected $importService;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container)
  {
    $instance = parent::create($container);
    $instance->importService = $container->get('whatsapp_controller_functions_michelob_corona_bot.prize_import');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId()
  {
    return 'whatsapp_controller_functions_michelob_corona_bot_prize_import_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state)
  {

    $form['description'] = [
      '#markup' => '<div class="messages messages--info" style="margin-bottom: 20px;">' .
      '<strong>' . $this->t('Formato del archivo de importación:') . '</strong><br>' .
      $this->t('El archivo debe tener las siguientes columnas:<br>') .
      '<code>Tipo, Nombre, Descripción, Stock, Máx. Ganadas/Usuario, Tipo Franja, Día/Fecha, Hora Inicio, Hora Fin</code><br><br>' .
      '<strong>' . $this->t('Columnas requeridas:') . '</strong><br>' .
      '• <strong>Tipo</strong> — SIXPACK, MEGA, BOLETOS PARTIDOS, CLUB TADA o CONSOLACION<br>' .
      '• <strong>Nombre</strong> — Nombre del premio<br>' .
      '• <strong>Stock</strong> — Cantidad total disponible (número ≥ 0)<br>' .
      '• <strong>Tipo Franja</strong> — daily, weekly o specific_date<br>' .
      '• <strong>Hora Inicio / Hora Fin</strong> — Formato HH:MM (ej: 10:00, 14:30)<br><br>' .
      '<strong>' . $this->t('Columnas opcionales:') . '</strong><br>' .
      '• <strong>Códigos Postales</strong> — Lista separada por "|" (ej: 06600|03100) o vacío (para todos).<br>' .
      '• <strong>Descripción</strong> — Descripción del premio (por defecto vacío)<br>' .
      '• <strong>Máx. Ganadas/Usuario</strong> — Veces que un usuario puede ganar este premio (por defecto 1)<br>' .
      '• <strong>Día/Fecha</strong> — lunes-domingo (weekly), YYYY-MM-DD (specific_date), vacío (daily)<br><br>' .
      '<strong>⚡ Premios CONSOLACION:</strong> No requieren datos de franja (Tipo Franja, Día/Fecha, Hora Inicio, Hora Fin). Se crean automáticamente con franja diaria todo el día.' .
      '</div>',
    ];

    $form['example'] = [
      '#type' => 'details',
      '#title' => $this->t('Ver ejemplo de archivo CSV'),
      '#open' => FALSE,
    ];

    $form['example']['content'] = [
      '#markup' => '<pre>' .
      'Tipo,Nombre,Descripción,Stock,Máx. Ganadas/Usuario,Tipo Franja,Día/Fecha,Hora Inicio,Hora Fin' . "\n" .
      'SIXPACK,Camiseta Corona,Camiseta talla M,100,1,weekly,lunes,10:00,14:00' . "\n" .
      'MEGA,Gorra Premium,Gorra ajustable,50,2,specific_date,2026-03-15,18:00,22:00' . "\n" .
      'CONSOLACION,Premio Diario,Descuento 10%,1000,3,,,,' . "\n" .
      'CONSOLACION,Sticker Digital,Premio consolación,500,1,,,,' .
      '</pre>',
    ];

    $form['import_file'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Archivo de importación'),
      '#description' => $this->t('Seleccione un archivo CSV o XLSX con los premios a importar. Tamaño máximo: 10 MB.'),
      '#upload_validators' => [
        'file_validate_extensions' => ['csv xlsx'],
        'file_validate_size' => [10 * 1024 * 1024],
      ],
      '#upload_location' => 'temporary://prize_imports',
      '#required' => TRUE,
    ];

    $form['mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Modo de importación'),
      '#options' => [
        'add' => $this->t('Solo agregar nuevos (no reemplaza premios existentes)'),
        'replace' => $this->t('Reemplazar todos - ADVERTENCIA: Eliminará todos los premios existentes'),
      ],
      '#default_value' => 'add',
      '#required' => TRUE,
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Importar Premios'),
      '#button_type' => 'primary',
    ];

    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancelar'),
      '#url' => Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.prize_list'),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state)
  {
    $file_id = $form_state->getValue('import_file');

    if (!empty($file_id) && is_array($file_id)) {
      $file = File::load(reset($file_id));

      if ($file) {
        $file_uri = $file->getFileUri();
        $extension = pathinfo($file->getFilename(), PATHINFO_EXTENSION);

        // Intentar parsear el archivo para validar formato.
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

          // Validar que tenga las columnas esperadas.
          $required_columns = [
            'Nombre',
            'Tipo',
            'Descripción',
            'Stock',
            'Tipo Franja',
            'Día/Fecha',
            'Hora Inicio',
            'Hora Fin'
          ];
          $first_row = reset($rows);
          $missing_columns = array_diff($required_columns, array_keys($first_row));

          if (!empty($missing_columns)) {
            $form_state->setErrorByName('import_file', $this->t('El archivo no tiene las columnas requeridas. Faltan: @columns', [
              '@columns' => implode(', ', $missing_columns),
            ]));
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
  public function submitForm(array &$form, FormStateInterface $form_state)
  {
    $file_id = $form_state->getValue('import_file');
    $mode = $form_state->getValue('mode');

    if (!empty($file_id) && is_array($file_id)) {
      $file = File::load(reset($file_id));

      if ($file) {
        // Marcar archivo como permanente.
        $file->setPermanent();
        $file->save();

        $file_uri = $file->getFileUri();
        $extension = pathinfo($file->getFilename(), PATHINFO_EXTENSION);

        // Parsear archivo.
        try {
          if ($extension === 'csv') {
            $rows = $this->importService->parseCsv($file_uri);
          }
          else {
            $rows = $this->importService->parseXlsx($file_uri);
          }

          // Si modo es reemplazar, eliminar todos los premios existentes.
          if ($mode === 'replace') {
            $this->deleteAllPrizes();
          }

          // Configurar batch.
          $batch = [
            'title' => $this->t('Importando premios...'),
            'init_message' => $this->t('Iniciando importación de @count premios...', ['@count' => count($rows)]),
            'progress_message' => $this->t('Procesados @current de @total premios.'),
            'error_message' => $this->t('La importación encontró un error.'),
            'operations' => [
              [
                [
                  '\Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\PrizeImportService',
                  'batchProcess',
                ],
                [$rows],
              ],
            ],
            'finished' => [
              '\Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\PrizeImportService',
              'batchFinished',
            ],
          ];

          batch_set($batch);

          // Redirigir a lista de premios después del batch.
          $form_state->setRedirect('whatsapp_controller_functions_michelob_corona_bot.prize_list');

        }
        catch (\Exception $e) {
          $this->messenger()->addError($this->t('Error al procesar el archivo: @error', [
            '@error' => $e->getMessage(),
          ]));
        }
      }
    }
  }

  /**
   * Elimina todos los premios existentes.
   */
  protected function deleteAllPrizes()
  {
    $database = \Drupal::database();

    // Eliminar franjas.
    $database->delete('michelob_corona_bot_prize_slot')->execute();

    // Eliminar premios.
    $database->delete('michelob_corona_bot_prize')->execute();

    $this->messenger()->addWarning($this->t('Se eliminaron todos los premios existentes.'));
  }

}
