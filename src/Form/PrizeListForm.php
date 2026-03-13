<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\Core\Link;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Form\EnforcedResponseException;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Formulario para listar premios.
 */
class PrizeListForm extends FormBase {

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
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container)
  {
    $instance = parent::create($container);
    $instance->prizeService = $container->get('whatsapp_controller_functions_michelob_corona_bot.prize');
    $instance->prizeSlotService = $container->get('whatsapp_controller_functions_michelob_corona_bot.prize_slot');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId()
  {
    return 'whatsapp_controller_functions_michelob_corona_bot_prize_list_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state)
  {

    $activate_id = $this->getRequest()->query->get('activate_prize');
    if ($activate_id && is_numeric($activate_id)) {

      if ($this->prizeService->updatePrize($activate_id, ['active' => 1])) {
        $this->messenger()->addStatus($this->t('Premio activado correctamente.'));
      }
      else {

        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error activating prize ID: @id', ['@id' => $activate_id]);
        $this->messenger()->addError($this->t('Error al activar el premio. Por favor intente nuevamente o contacte al administrador.'));
      }

      $url = Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.prize_list')->toString();
      $response = new RedirectResponse($url);
      throw new EnforcedResponseException($response);
    }

    // Botón para agregar nuevo premio.
    $form['add_prize'] = [
      '#type' => 'link',
      '#title' => $this->t('+ Agregar Nuevo Premio'),
      '#url' => Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.prize_add'),
      '#attributes' => [
        'class' => ['button', 'button--primary', 'button--action'],
      ],
    ];

    // Filtros.
    $form['filters'] = [
      '#type' => 'details',
      '#title' => $this->t('Filtros'),
      '#open' => TRUE,
    ];

    $form['filters']['tipo_filter'] = [
      '#type' => 'select',
      '#title' => $this->t('Tipo'),
      '#options' => [
        'all' => $this->t('-- Todos los Tipos --'),
        'default' => 'DEFAULT',
        'mega' => 'MEGA',
        'boletos_partidos' => 'BOLETOS PARTIDOS',
        'club_tada' => 'CLUB TADA',
        'consolacion' => 'CONSOLACION',
        'premio_leyenda' => 'PREMIO LEYENDA',
      ],
      '#default_value' => $form_state->getValue('tipo_filter', 'all'),
    ];

    // Obtener todos los premios para el select.
    $all_prizes = $this->prizeService->getAllPrizes();
    $prize_options = ['all' => $this->t('-- Todos los Premios --')];
    foreach ($all_prizes as $prize) {
      $prize_options[$prize->id] = $prize->name;
    }

    $form['filters']['prize_filter'] = [
      '#type' => 'select',
      '#title' => $this->t('Premio'),
      '#options' => $prize_options,
      '#default_value' => $form_state->getValue('prize_filter', 'all'),
    ];

    $form['filters']['status_filter'] = [
      '#type' => 'select',
      '#title' => $this->t('Estado'),
      '#options' => [
        'all' => $this->t('Todos'),
        'active' => $this->t('Activos'),
        'inactive' => $this->t('Inactivos'),
      ],
      '#default_value' => $form_state->getValue('status_filter', 'all'),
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

    $form['filters']['import_prizes'] = [
      '#type' => 'link',
      '#title' => $this->t('📤 Importar Premios'),
      '#url' => Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.prize_import'),
      '#attributes' => ['class' => ['button', 'button--primary', 'button--action'], 'style' => 'margin-left: 10px;'],
    ];

    // Aplicar filtros.
    $prizes = $all_prizes;

    // Filtro por premio específico.
    $prize_filter = $form_state->getValue('prize_filter', 'all');
    if ($prize_filter !== 'all') {
      $prizes = array_filter($prizes, function ($p) use ($prize_filter) {
        return $p->id == $prize_filter;
      });
    }

    // Filtro por estado.
    $status_filter = $form_state->getValue('status_filter', 'all');
    if ($status_filter === 'active') {
      $prizes = array_filter($prizes, function ($p) {
        return $p->active == 1;
      });
    }
    elseif ($status_filter === 'inactive') {
      $prizes = array_filter($prizes, function ($p) {
        return $p->active == 0;
      });
    }

    // Filtro por tipo.
    $tipo_filter = $form_state->getValue('tipo_filter', 'all');
    if ($tipo_filter !== 'all') {
      $prizes = array_filter($prizes, function ($p) use ($tipo_filter) {
        return ($p->prize_type ?? '') === $tipo_filter;
      });
    }

    // Tabla de premios.
    $header = [
      'id' => $this->t('ID'),
      'prize_type' => $this->t('Tipo'),
      'name' => $this->t('Nombre'),
      'stock' => $this->t('Stock Total'),
      'stock_available' => $this->t('Stock Disponible'),
      'max_wins_per_user' => $this->t('Máx. Ganadas/Usuario'),
      'num_slots' => $this->t('Franjas Activas'),
      'postal_codes' => $this->t('CPs'),
      'status' => $this->t('Estado'),
      'operations' => $this->t('Acciones'),
    ];

    $rows = [];
    foreach ($prizes as $prize) {
      $isAllDay = in_array(($prize->prize_type ?? ''), ['CONSOLACION', 'DEFAULT']);
      $slots = $this->prizeSlotService->getSlotsByPrize($prize->id);
      $numSlots = count($slots);

      // Enlaces de acciones.
      $edit_url = Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.prize_edit', ['prize_id' => $prize->id]);
      $edit_link = Link::fromTextAndUrl($this->t('Editar'), $edit_url)->toString();

      $delete_url = Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.prize_delete', ['prize_id' => $prize->id]);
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

      if ($prize->active == 0) {
        $activate_url = Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.prize_list', [], ['query' => ['activate_prize' => $prize->id]]);
        $operations .= ' | ' . Link::fromTextAndUrl($this->t('Activar'), $activate_url)->toString();
      }

      $rows[] = [
        'id' => $prize->id,
        'prize_type' => $prize->prize_type ?? '',
        'name' => $prize->name,
        'stock' => $prize->stock,
        'stock_available' => [
          'data' => [
            '#markup' => '<strong>' . $prize->stock_available . '</strong>',
          ],
        ],
        'max_wins_per_user' => $prize->max_wins_per_user ?? 1,
        'num_slots' => $isAllDay ? [
          'data' => [
            '#markup' => '<span style="color: #0277bd;">🕐 Todo el día</span>',
          ],
        ] : $numSlots,
        'postal_codes' => [
          'data' => [
            '#markup' => ($prize->postal_code_mode ?? 'all') === 'specific'
              ? '<span style="color: #e65100;">📍 ' . count($this->prizeService->getPostalCodesByPrize($prize->id)) . ' seleccionados</span>'
              : '<span style="color: #2e7d32;">🌎 Todos</span>',
          ],
        ],
        'status' => [
          'data' => [
            '#markup' => $prize->active ? '<span style="color: green;">●</span> ' . $this->t('Activo') : '<span style="color: red;">●</span> ' . $this->t('Inactivo'),
          ],
        ],
        'operations' => [
          'data' => [
            '#markup' => $operations,
          ],
        ],
      ];
    }

    $form['prizes_table'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No hay premios registrados. <a href=":url">Agregar primer premio</a>', [
        ':url' => Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.prize_add')->toString(),
      ]),
    ];

    // Resumen.
    $total_prizes = count($prizes);
    $active_prizes = count(array_filter($prizes, fn($p) => $p->active == 1));

    // Solo contar stock de mega, club_tada, boletos_partidos y premio_leyenda.
    $prizes_for_stock = array_filter($prizes, function($p) {
      $type = strtolower($p->prize_type ?? '');
      return in_array($type, ['mega', 'club_tada', 'boletos_partidos', 'premio_leyenda']);
    });
    $total_stock = array_sum(array_column($prizes_for_stock, 'stock_available'));

    $form['summary'] = [
      '#markup' => '<div class="prize-summary" style="margin-top: 20px; padding: 15px; background: #f5f5f5; border-radius: 5px;">' .
      '<strong>' . $this->t('Resumen:') . '</strong> ' .
      $this->t('@total premios (@active activos) | Stock disponible total: @stock', [
        '@total' => $total_prizes,
        '@active' => $active_prizes,
        '@stock' => $total_stock,
      ]) .
      '</div>',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state)
  {
    $trigger = $form_state->getTriggeringElement();

    if ($trigger['#name'] === 'filter') {
      // Filtrar: mantener los valores en form_state.
      $this->messenger()->addStatus($this->t('Filtros aplicados.'));
      $form_state->setRebuild();
    }
    elseif ($trigger['#name'] === 'reset') {
      // Limpiar filtros: resetear valores.
      $form_state->setValue('prize_filter', 'all');
      $form_state->setValue('status_filter', 'all');
      $form_state->setValue('tipo_filter', 'all');
      $this->messenger()->addStatus($this->t('Filtros limpiados.'));
      $form_state->setRebuild();
    }
    elseif ($trigger['#name'] === 'export_csv') {
      // Exportar a CSV.
      $this->exportToCsv($form_state);
    }
    elseif ($trigger['#name'] === 'export_xlsx') {
      // Exportar a XLSX.
      $this->exportToXlsx($form_state);
    }
  }

  /**
   * Obtiene los premios filtrados según el form_state.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Form state.
   *
   * @return array
   *   Array de premios filtrados.
   */
  protected function getFilteredPrizes(FormStateInterface $form_state)
  {
    $all_prizes = $this->prizeService->getAllPrizes();

    // Filtro por premio específico.
    $prize_filter = $form_state->getValue('prize_filter', 'all');
    if ($prize_filter !== 'all') {
      $all_prizes = array_filter($all_prizes, function ($p) use ($prize_filter) {
        return $p->id == $prize_filter;
      });
    }

    // Filtro por estado.
    $status_filter = $form_state->getValue('status_filter', 'all');
    if ($status_filter === 'active') {
      $all_prizes = array_filter($all_prizes, function ($p) {
        return $p->active == 1;
      });
    }
    elseif ($status_filter === 'inactive') {
      $all_prizes = array_filter($all_prizes, function ($p) {
        return $p->active == 0;
      });
    }

    // Filtro por tipo.
    $tipo_filter = $form_state->getValue('tipo_filter', 'all');
    if ($tipo_filter !== 'all') {
      $all_prizes = array_filter($all_prizes, function ($p) use ($tipo_filter) {
        return ($p->prize_type ?? '') === $tipo_filter;
      });
    }

    return $all_prizes;
  }

  /**
   * Exporta los premios filtrados a CSV.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Form state.
   */
  protected function exportToCsv(FormStateInterface $form_state)
  {
    $prizes = $this->getFilteredPrizes($form_state);

    // Nombre del archivo.
    $filename = 'premios_' . date('Y-m-d_H-i-s') . '.csv';

    // Headers para forzar descarga.
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    // Abrir output stream.
    $output = fopen('php://output', 'w');

    // BOM para UTF-8 (para que Excel lo reconozca).
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // Header del CSV.
    fputcsv($output, [
      'ID',
      'Tipo',
      'Nombre',
      'Descripción',
      'Stock Total',
      'Stock Disponible',
      'Máx. Ganadas/Usuario',
      'Franjas Activas',
      'Estado',
      'Fecha Creación',
    ]);

    // Datos.
    foreach ($prizes as $prize) {
      $slots = $this->prizeSlotService->getSlotsByPrize($prize->id);
      $numSlots = count($slots);

      fputcsv($output, [
        $prize->id,
        $prize->prize_type ?? '',
        $prize->name,
        $prize->description ?? '',
        $prize->stock,
        $prize->stock_available,
        $prize->max_wins_per_user ?? 1,
        $numSlots,
        $prize->active ? 'Activo' : 'Inactivo',
        $prize->created_at ?? '',
      ]);
    }

    fclose($output);
    exit();
  }

  /**
   * Exporta los premios filtrados a XLSX.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Form state.
   */
  protected function exportToXlsx(FormStateInterface $form_state)
  {
    $prizes = $this->getFilteredPrizes($form_state);

    // Verificar si PhpSpreadsheet está disponible.
    if (!class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
      $this->messenger()->addError($this->t('PhpSpreadsheet no está instalado. Use exportación CSV.'));
      $form_state->setRebuild();
      return;
    }

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    // Título del documento.
    $sheet->setTitle('Premios');

    // Header con estilo.
    $headers = [
      'ID',
      'Tipo',
      'Nombre',
      'Descripción',
      'Stock Total',
      'Stock Disponible',
      'Máx. Ganadas/Usuario',
      'Franjas Activas',
      'Estado',
      'Fecha Creación',
    ];
    $col = 'A';
    foreach ($headers as $header) {
      $sheet->setCellValue($col . '1', $header);
      $sheet->getStyle($col . '1')->getFont()->setBold(TRUE);
      $sheet->getStyle($col . '1')->getFill()
        ->setFillType(Fill::FILL_SOLID)
        ->getStartColor()->setARGB('FFE0E0E0');
      $col++;
    }

    // Datos.
    $row = 2;
    foreach ($prizes as $prize) {
      $slots = $this->prizeSlotService->getSlotsByPrize($prize->id);
      $numSlots = count($slots);

      $sheet->setCellValue('A' . $row, $prize->id);
      $sheet->setCellValue('B' . $row, $prize->prize_type ?? '');
      $sheet->setCellValue('C' . $row, $prize->name);
      $sheet->setCellValue('D' . $row, $prize->description ?? '');
      $sheet->setCellValue('E' . $row, $prize->stock);
      $sheet->setCellValue('F' . $row, $prize->stock_available);
      $sheet->setCellValue('G' . $row, $prize->max_wins_per_user ?? 1);
      $sheet->setCellValue('H' . $row, $numSlots);
      $sheet->setCellValue('I' . $row, $prize->active ? 'Activo' : 'Inactivo');
      $sheet->setCellValue('J' . $row, $prize->created_at ?? '');

      $row++;
    }

    // Auto-ajustar columnas.
    foreach (range('A', 'J') as $col) {
      $sheet->getColumnDimension($col)->setAutoSize(TRUE);
    }

    // Nombre del archivo.
    $filename = 'premios_' . date('Y-m-d_H-i-s') . '.xlsx';

    // Headers para forzar descarga.
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    // Escribir archivo.
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit();
  }

}
