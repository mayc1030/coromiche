<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

use PhpOffice\PhpSpreadsheet\IOFactory;
use Drupal\Core\Database\Connection;
use Psr\Log\LoggerInterface;

/**
 * Service for importing stores from CSV/XLSX.
 */
class StoreImportService {

  /**
   * Database connection.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  /**
   * Store service.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\StoreService
   */
  protected $storeService;

  /**
   * Logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * Constructor.
   */
  public function __construct(Connection $database, StoreService $storeService, LoggerInterface $logger) {
    $this->database = $database;
    $this->storeService = $storeService;
    $this->logger = $logger;
  }

  /**
   * Parse a CSV file and return rows as associative arrays.
   *
   * @param string $uri
   *   File URI.
   *
   * @return array
   *   Array of associative arrays.
   */
  public function parseCsv($uri) {
    $rows = [];
    $real_path = \Drupal::service('file_system')->realpath($uri);

    if (!$real_path || !file_exists($real_path)) {
      throw new \Exception('No se puede leer el archivo.');
    }

    $handle = fopen($real_path, 'r');
    if (!$handle) {
      throw new \Exception('No se puede abrir el archivo.');
    }

    // Detect BOM and skip it.
    $bom = fread($handle, 3);
    if ($bom !== "\xEF\xBB\xBF") {
      rewind($handle);
    }

    // Read header.
    $header = fgetcsv($handle);
    if (!$header) {
      fclose($handle);
      throw new \Exception('El archivo está vacío.');
    }

    // Trim header values.
    $header = array_map('trim', $header);

    while (($data = fgetcsv($handle)) !== FALSE) {
      if (count($data) !== count($header)) {
        continue;
      }
      $row = array_combine($header, $data);
      $rows[] = $row;
    }

    fclose($handle);
    return $rows;
  }

  /**
   * Parse an XLSX file and return rows as associative arrays.
   *
   * @param string $uri
   *   File URI.
   *
   * @return array
   *   Array of associative arrays.
   */
  public function parseXlsx($uri) {
    $real_path = \Drupal::service('file_system')->realpath($uri);

    if (!class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
      throw new \Exception('PhpSpreadsheet no está instalado.');
    }

    $spreadsheet = IOFactory::load($real_path);
    $sheet = $spreadsheet->getActiveSheet();
    $rows = [];
    $header = [];

    foreach ($sheet->getRowIterator() as $rowIndex => $row) {
      $cellIterator = $row->getCellIterator();
      $cellIterator->setIterateOnlyExistingCells(FALSE);
      $data = [];

      foreach ($cellIterator as $cell) {
        $data[] = trim($cell->getValue() ?? '');
      }

      if ($rowIndex === 1) {
        $header = $data;
        continue;
      }

      if (count($data) === count($header)) {
        $rows[] = array_combine($header, $data);
      }
    }

    return $rows;
  }

  /**
   * Batch process callback for importing stores.
   *
   * @param array $rows
   *   The rows to process.
   * @param array $context
   *   The batch context.
   */
  public static function batchProcess(array $rows, array &$context) {
    if (!isset($context['sandbox']['progress'])) {
      $context['sandbox']['progress'] = 0;
      $context['sandbox']['max'] = count($rows);
      $context['results']['imported'] = 0;
      $context['results']['errors'] = 0;
    }

    $store_service = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.store');
    $batch_size = 50;
    $start = $context['sandbox']['progress'];
    $end = min($start + $batch_size, $context['sandbox']['max']);

    for ($i = $start; $i < $end; $i++) {
      $row = $rows[$i];

      try {
        $store_data = [
          'store_id' => trim($row['store_id'] ?? $row['ID'] ?? ''),
          'name' => trim($row['name'] ?? $row['Nombre'] ?? ''),
          'channel' => strtolower(trim($row['channel'] ?? $row['Canal'] ?? '')),
          'address' => trim($row['address'] ?? $row['Dirección'] ?? $row['Direccion'] ?? ''),
          'lat' => floatval($row['lat'] ?? $row['Latitud'] ?? 0),
          'lng' => floatval($row['lng'] ?? $row['Longitud'] ?? 0),
        ];

        if (empty($store_data['store_id']) || empty($store_data['name'])) {
          $context['results']['errors']++;
          continue;
        }

        $store_service->upsertStore($store_data);
        $context['results']['imported']++;
      }
      catch (\Exception $e) {
        $context['results']['errors']++;
        \Drupal::logger('michelob_corona_bot')->error('Error importing store row @i: @error', [
          '@i' => $i,
          '@error' => $e->getMessage(),
        ]);
      }

      $context['sandbox']['progress']++;
    }

    $context['finished'] = $context['sandbox']['progress'] / $context['sandbox']['max'];
    $context['message'] = t('Procesadas @current de @total tiendas.', [
      '@current' => $context['sandbox']['progress'],
      '@total' => $context['sandbox']['max'],
    ]);
  }

  /**
   * Batch finished callback.
   */
  public static function batchFinished($success, $results, $operations) {
    if ($success) {
      $imported = $results['imported'] ?? 0;
      $errors = $results['errors'] ?? 0;
      \Drupal::messenger()->addStatus(t('Importación completada: @imported tiendas importadas, @errors errores.', [
        '@imported' => $imported,
        '@errors' => $errors,
      ]));
    }
    else {
      \Drupal::messenger()->addError(t('La importación encontró un error.'));
    }
  }

}
