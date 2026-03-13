<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

use PhpOffice\PhpSpreadsheet\IOFactory;
use Drupal\Core\Database\Connection;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Servicio para importación masiva de premios.
 */
class PrizeImportService {

  use StringTranslationTrait;

  /**
   * Database connection.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  /**
   * PrizeService.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\PrizeService
   */
  protected $prizeService;

  /**
   * PrizeSlotService.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\PrizeSlotService
   */
  protected $prizeSlotService;

  /**
   * Logger.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected $logger;

  /**
   * Constructor.
   */
  public function __construct(
    Connection $database,
    PrizeService $prize_service,
    PrizeSlotService $prize_slot_service,
    LoggerChannelFactoryInterface $logger_factory
    )
  {
    $this->database = $database;
    $this->prizeService = $prize_service;
    $this->prizeSlotService = $prize_slot_service;
    $this->logger = $logger_factory->get('michelob_corona_bot');
  }

  /**
   * Parsea archivo CSV.
   *
   * @param string $file_uri
   *   URI del archivo.
   *
   * @return array
   *   Array de filas parseadas.
   */
  public function parseCsv($file_uri)
  {
    $rows = [];
    $file_path = \Drupal::service('file_system')->realpath($file_uri);

    if (($handle = fopen($file_path, 'r')) !== FALSE) {
      // Leer header y limpiar espacios.
      $header = fgetcsv($handle);

      if ($header) {
        // Eliminar BOM del primer elemento.
        if (isset($header[0])) {
          $bom = pack('H*', 'EFBBBF');
          $header[0] = preg_replace("/^$bom/", '', $header[0]);
        }

        // Limpiar espacios en blanco de todos los encabezados.
        $header = array_map('trim', $header);
      }

      // Leer filas de datos.
      while (($data = fgetcsv($handle)) !== FALSE) {
        if (count($data) === count($header)) {
          $rows[] = array_combine($header, $data);
        }
      }
      fclose($handle);
    }

    return $rows;
  }

  /**
   * Parsea archivo XLSX.
   *
   * @param string $file_uri
   *   URI del archivo.
   *
   * @return array
   *   Array de filas parseadas.
   */
  public function parseXlsx($file_uri)
  {
    $rows = [];

    if (!class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
      throw new \Exception($this->t('PhpSpreadsheet no está instalado.'));
    }

    $file_path = \Drupal::service('file_system')->realpath($file_uri);
    $spreadsheet = IOFactory::load($file_path);
    $sheet = $spreadsheet->getActiveSheet();
    $data = $sheet->toArray();

    // Primera fila es el header.
    $header = array_shift($data);

    foreach ($data as $row_data) {
      if (count($row_data) === count($header)) {
        $rows[] = array_combine($header, $row_data);
      }
    }

    return $rows;
  }

  /**
   * Valida una fila de datos.
   *
   * @param array $row
   *   Datos de la fila.
   *
   * @return array
   *   Array con 'valid' => bool y 'errors' => array.
   */
  public function validateRow(array $row)
  {
    $errors = [];

    // Validar campos requeridos.
    if (empty($row['Nombre'])) {
      $errors[] = $this->t('El campo "Nombre" es requerido.');
    }

    if (!isset($row['Stock']) || !is_numeric($row['Stock']) || $row['Stock'] < 0) {
      $errors[] = $this->t('El campo "Stock" debe ser un número mayor o igual a 0.');
    }

    // Validar tipo de premio (requerido).
    $valid_prize_types = ['SIXPACK', 'MEGA', 'BOLETOS PARTIDOS', 'CLUB TADA', 'CONSOLACION'];
    if (empty($row['Tipo']) || !in_array(strtoupper(trim($row['Tipo'])), $valid_prize_types)) {
      $errors[] = $this->t('El campo "Tipo" es requerido y debe ser: SIXPACK, MEGA, BOLETOS PARTIDOS, CLUB TADA o CONSOLACION.');
    }

    // Validar máx. ganadas por usuario (opcional, default 1).
    if (isset($row['Máx. Ganadas/Usuario']) && (!is_numeric($row['Máx. Ganadas/Usuario']) || $row['Máx. Ganadas/Usuario'] < 1)) {
      $errors[] = $this->t('El campo "Máx. Ganadas/Usuario" debe ser un número mayor o igual a 1.');
    }

    // Los premios CONSOLACION no requieren datos de franja horaria.
    $is_consolacion = !empty($row['Tipo']) && strtoupper(trim($row['Tipo'])) === 'CONSOLACION';

    if (!$is_consolacion) {
      // Validar tipo de franja.
      $valid_types = ['daily', 'weekly', 'specific_date'];
      if (!in_array($row['Tipo Franja'] ?? '', $valid_types)) {
        $errors[] = $this->t('Tipo Franja debe ser: daily, weekly o specific_date.');
      }

      // Validar día/fecha según tipo.
      if (($row['Tipo Franja'] ?? '') === 'weekly' && empty($row['Día/Fecha'])) {
        $errors[] = $this->t('Para franjas semanales, debe especificar el día de la semana.');
      }

      if (($row['Tipo Franja'] ?? '') === 'specific_date' && empty($row['Día/Fecha'])) {
        $errors[] = $this->t('Para franjas de fecha específica, debe especificar la fecha (YYYY-MM-DD).');
      }

      // Validar horarios.
      if (empty($row['Hora Inicio']) || empty($row['Hora Fin'])) {
        $errors[] = $this->t('Hora Inicio y Hora Fin son requeridas.');
      }
      else {
        // Validar formato HH:MM.
        if (!preg_match('/^\d{2}:\d{2}$/', $row['Hora Inicio'])) {
          $errors[] = $this->t('Hora Inicio debe tener formato HH:MM.');
        }
        if (!preg_match('/^\d{2}:\d{2}$/', $row['Hora Fin'])) {
          $errors[] = $this->t('Hora Fin debe tener formato HH:MM.');
        }
      }
    }

    return [
      'valid' => empty($errors),
      'errors' => $errors,
    ];
  }

  /**
   * Resuelve IDs de códigos postales a partir de una cadena separada por |.
   */
  protected function resolvePostalCodeIds($postalCodesStr)
  {
    $codes = array_map('trim', explode('|', $postalCodesStr));
    $ids = [];
    foreach ($codes as $code) {
      if (empty($code)) {
        continue;
      }
      $id = $this->database->select('michelob_corona_bot_postal_code', 'p')
        ->fields('p', ['id'])
        ->condition('postal_code', $code)
        ->execute()
        ->fetchField();
      if ($id) {
        $ids[] = $id;
      }
    }
    return $ids;
  }

  /**
   * Importa un premio desde una fila de datos.
   *
   * @param array $row
   *   Datos de la fila.
   *
   * @return array
   *   Array con 'success' => bool, 'message' => string, 'errors' => array.
   */
  public function importPrize(array $row)
  {
    try {
      // Validar fila.
      $validation = $this->validateRow($row);
      if (!$validation['valid']) {
        return [
          'success' => FALSE,
          'message' => $this->t('Errores de validación'),
          'errors' => $validation['errors'],
        ];
      }

      $is_consolacion = !empty($row['Tipo']) && strtoupper(trim($row['Tipo'])) === 'CONSOLACION';

      // Determinar modo de códigos postales.
      $postal_codes_str = $row['Códigos Postales'] ?? '';
      $postal_code_mode = 'all';
      $postalCodeIds = [];
      if (!empty($postal_codes_str) && strtoupper(trim($postal_codes_str)) !== 'TODOS') {
        $postal_code_mode = 'specific';
        $postalCodeIds = $this->resolvePostalCodeIds($postal_codes_str);

        if (empty($postalCodeIds)) {
          return [
            'success' => FALSE,
            'message' => $this->t('Errores de validación de Códigos Postales'),
            'errors' => [$this->t('Se especificaron códigos postales pero ninguno es válido o se encontró en el sistema. Debe haber al menos un código válido.')],
          ];
        }
      }

      // Crear premio.
      $prize_data = [
        'name' => $row['Nombre'],
        'description' => $row['Descripción'] ?? '',
        'stock' => (int) $row['Stock'],
        'max_wins_per_user' => isset($row['Máx. Ganadas/Usuario']) ? (int) $row['Máx. Ganadas/Usuario'] : 1,
        'prize_type' => $row['Tipo'] ?? '',
        'postal_code_mode' => $postal_code_mode,
        'active' => 1,
      ];

      $prize_id = $this->prizeService->createPrize($prize_data);

      if (!$prize_id) {
        return [
          'success' => FALSE,
          'message' => $this->t('Error al crear el premio'),
          'errors' => [$this->t('No se pudo guardar el premio en la base de datos.')],
        ];
      }

      // Crear franja horaria.
      if ($is_consolacion) {
        // Premios CONSOLACION: franja automática todo el día, sin validar solapamiento.
        $slot_data = [
          'prize_id' => $prize_id,
          'recurrence_type' => 'daily',
          'start_time' => '00:00:00',
          'end_time' => '23:59:00',
          'active' => 1,
        ];
      }
      else {
        // Otros premios: usar datos del archivo.
        $slot_data = [
          'prize_id' => $prize_id,
          'recurrence_type' => $row['Tipo Franja'],
          'start_time' => $row['Hora Inicio'] . ':00',
          'end_time' => $row['Hora Fin'] . ':00',
          'active' => 1,
        ];

        // Agregar día o fecha según tipo.
        if ($row['Tipo Franja'] === 'weekly') {
          $slot_data['day_of_week'] = strtolower($row['Día/Fecha']);
        }
        elseif ($row['Tipo Franja'] === 'specific_date') {
          $slot_data['specific_date'] = $row['Día/Fecha'];
        }

        // Validar solapamiento.
        $overlap_validation = $this->prizeSlotService->validateOverlap($slot_data);
        if (!$overlap_validation['valid']) {
          // Eliminar premio creado si hay solapamiento.
          $this->prizeService->deletePrize($prize_id);

          $conflicts = [];
          foreach ($overlap_validation['conflicts'] as $conflict) {
            $conflict_prize = $this->prizeService->getPrizeById($conflict->prize_id);
            $conflicts[] = $this->t('Premio: @name (@type, @time)', [
              '@name' => $conflict_prize->name,
              '@type' => $conflict->recurrence_type === 'daily' ? 'Diaria' :
              ($conflict->recurrence_type === 'weekly' ? 'Semanal - ' . $conflict->day_of_week :
              'Fecha específica - ' . $conflict->specific_date),
              '@time' => substr($conflict->start_time, 0, 5) . ' - ' . substr($conflict->end_time, 0, 5),
            ]);
          }

          return [
            'success' => FALSE,
            'message' => $this->t('Franja horaria se solapa con premios existentes'),
            'errors' => $conflicts,
          ];
        }
      }

      // Crear franja.
      $slot_id = $this->prizeSlotService->createSlot($slot_data);

      if (!$slot_id) {
        // Eliminar premio si no se pudo crear franja.
        $this->prizeService->deletePrize($prize_id);
        return [
          'success' => FALSE,
          'message' => $this->t('Error al crear la franja horaria'),
          'errors' => [$this->t('No se pudo guardar la franja horaria.')],
        ];
      }

      // Guardar códigos postales si hay seleccionados.
      if ($postal_code_mode === 'specific' && !empty($postalCodeIds)) {
        $this->prizeService->savePostalCodes($prize_id, $postalCodeIds);
      }

      return [
        'success' => TRUE,
        'message' => $this->t('Premio "@name" importado exitosamente.', ['@name' => $row['Nombre']]),
        'errors' => [],
      ];

    }
    catch (\Exception $e) {
      $this->logger->error('Error importando premio: @error', ['@error' => $e->getMessage()]);
      return [
        'success' => FALSE,
        'message' => $this->t('Error inesperado'),
        'errors' => [$e->getMessage()],
      ];
    }
  }

  /**
   * Procesa un lote de premios (Batch callback).
   *
   * @param array $rows
   *   Filas a procesar.
   * @param array $context
   *   Contexto del batch.
   */
  public static function batchProcess(array $rows, array &$context)
  {
    $service = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.prize_import');

    if (!isset($context['results']['success'])) {
      $context['results']['success'] = [];
      $context['results']['errors'] = [];
      $context['results']['total'] = count($rows);
    }

    // Procesar hasta 20 filas por lote.
    $limit = 20;
    if (!isset($context['sandbox']['progress'])) {
      $context['sandbox']['progress'] = 0;
      $context['sandbox']['max'] = count($rows);
    }

    $start = $context['sandbox']['progress'];
    $end = min($start + $limit, $context['sandbox']['max']);

    for ($i = $start; $i < $end; $i++) {
      $result = $service->importPrize($rows[$i]);

      if ($result['success']) {
        $context['results']['success'][] = [
          'name' => $rows[$i]['Nombre'],
          'message' => $result['message'],
        ];
      }
      else {
        $context['results']['errors'][] = [
          'name' => $rows[$i]['Nombre'] ?? 'Fila ' . ($i + 1),
          'message' => $result['message'],
          'errors' => $result['errors'],
        ];
      }

      $context['sandbox']['progress']++;
      $context['message'] = t('Procesados @current de @total premios...', [
        '@current' => $context['sandbox']['progress'],
        '@total' => $context['sandbox']['max'],
      ]);
    }

    if ($context['sandbox']['progress'] < $context['sandbox']['max']) {
      $context['finished'] = $context['sandbox']['progress'] / $context['sandbox']['max'];
    }
    else {
      $context['finished'] = 1;
    }
  }

  /**
   * Callback al finalizar batch.
   *
   * @param bool $success
   *   Si el batch fue exitoso.
   * @param array $results
   *   Resultados del batch.
   * @param array $operations
   *   Operaciones restantes.
   */
  public static function batchFinished($success, array $results, array $operations)
  {
    $messenger = \Drupal::messenger();

    if ($success) {
      $success_count = count($results['success'] ?? []);
      $error_count = count($results['errors'] ?? []);

      $messenger->addStatus(t('Importación completada: @success éxitos, @errors errores.', [
        '@success' => $success_count,
        '@errors' => $error_count,
      ]));

      // Mostrar errores si los hay.
      if ($error_count > 0) {
        $error_messages = [];
        foreach ($results['errors'] as $error) {
          $error_details = implode(', ', $error['errors']);
          $error_messages[] = t('@name: @message - @details', [
            '@name' => $error['name'],
            '@message' => $error['message'],
            '@details' => $error_details,
          ]);
        }
        $messenger->addWarning(t('Errores encontrados:<br>- @errors', [
          '@errors' => implode('<br>- ', array_slice($error_messages, 0, 10)),
        ]));

        if ($error_count > 10) {
          $messenger->addWarning(t('... y @more errores más.', [
            '@more' => $error_count - 10,
          ]));
        }
      }
    }
    else {
      $messenger->addError(t('La importación no se pudo completar.'));
    }
  }

}
