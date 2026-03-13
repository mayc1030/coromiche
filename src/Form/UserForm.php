<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\Core\Link;
use Drupal\Core\Database\Database;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Drupal\Core\Form\EnforcedResponseException;

/**
 * Formulario para listar usuarios del bot.
 */
class UserForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId()
  {
    return 'whatsapp_controller_functions_michelob_corona_bot_user_admin_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state)
  {
    // Filtros.
    $form['filters'] = [
      '#type' => 'details',
      '#title' => $this->t('Filtros de Búsqueda'),
      '#open' => TRUE,
    ];

    $form['filters']['phone_filter'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Teléfono'),
      '#default_value' => $form_state->getValue('phone_filter', ''),
      '#description' => $this->t('Buscar por número de teléfono exacto o parcial.'),
      '#size' => 20,
    ];

    $form['filters']['date_from'] = [
      '#type' => 'date',
      '#title' => $this->t('Fecha Registro Desde'),
      '#default_value' => $form_state->getValue('date_from', ''),
    ];

    $form['filters']['date_to'] = [
      '#type' => 'date',
      '#title' => $this->t('Fecha Registro Hasta'),
      '#default_value' => $form_state->getValue('date_to', ''),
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
      '#submit' => ['::exportToCsv'],
    ];

    $form['filters']['export_xlsx'] = [
      '#type' => 'submit',
      '#value' => $this->t('📊 Exportar XLSX'),
      '#name' => 'export_xlsx',
      '#attributes' => ['class' => ['button', 'button--action']],
      '#submit' => ['::exportToXlsx'],
    ];

    // Preparar y ejecutar la consulta a la base de datos con paginación.
    $query = $this->buildUserQuery($form_state);

    // Clonar query para contar el total antes de Paginator.
    $count_query = clone $query;
    $total_users = $count_query->countQuery()->execute()->fetchField();

    // Aplicar paginador.
    $query->extend('Drupal\Core\Database\Query\PagerSelectExtender')->limit(50);
    $results = $query->execute()->fetchAll();

    // Tabla de usuarios.
    $header = [
      'id' => $this->t('ID'),
      'phone' => $this->t('Teléfono'),
      'name' => $this->t('Nombre Completo'),
      'email' => $this->t('Email'),
      'gender' => $this->t('Género'),
      'city' => $this->t('Ciudad'),
      'origin' => $this->t('Origen'),
      'created_at' => $this->t('Fecha Registro'),
      'total_prizes' => $this->t('Premios Ganados'),
      'total_trivias' => $this->t('Trivias Respondidas'),
      'status' => $this->t('Estado'),
      'operations' => $this->t('Acciones'),
    ];

    $form['users_table'] = [
      '#type' => 'table',
      '#header' => $header,
      '#empty' => $this->t('No hay usuarios que coincidan con los criterios de búsqueda.'),
    ];

    foreach ($results as $user) {
      $fullName = trim(($user->name ?? '') . ' ' . ($user->lastname ?? ''));
      if (empty($fullName)) {
        $fullName = '-';
      }

      $is_blocked = !empty($user->is_blocked);
      $status_text = $is_blocked ? 'Bloqueado 🔴' : 'Activo 🟢';

      $form['users_table'][$user->id] = [
        'id' => ['#markup' => $user->id],
        'phone' => ['#markup' => $user->phone],
        'name' => ['#markup' => $fullName],
        'email' => ['#markup' => $user->email ?: '-'],
        'gender' => ['#markup' => $user->gender ?: '-'],
        'city' => ['#markup' => $user->city ?: '-'],
        'origin' => ['#markup' => $user->origin_record ?: '-'],
        'created_at' => ['#markup' => $user->created_at],
        'total_prizes' => ['#markup' => '<strong>' . ($user->total_prizes ?? 0) . '</strong>'],
        'total_trivias' => ['#markup' => '<strong>' . ($user->total_trivias ?? 0) . '</strong>'],
        'status' => ['#markup' => $status_text],
        'operations' => [
          '#type' => 'submit',
          '#value' => $is_blocked ? $this->t('Desbloquear') : $this->t('Bloquear'),
          '#name' => 'toggle_block_' . $user->id,
          '#submit' => ['::toggleBlockUser'],
          '#attributes' => [
            'class' => ['button', 'button--small'],
            'data-user-id' => $user->id,
          ],
        ],
      ];
    }

    // Paginador.
    $form['pager'] = [
      '#type' => 'pager',
    ];

    // Resumen.
    $form['summary'] = [
      '#markup' => '<div class="user-summary" style="margin-top: 20px; padding: 15px; background: #f5f5f5; border-radius: 5px;">' .
      '<strong>' . $this->t('Resumen:') . '</strong> ' .
      $this->t('Total de usuarios encontrados: @total', [
        '@total' => $total_users,
      ]) .
      '</div>',
    ];

    return $form;
  }

  /**
   * Construye la consulta base para obtener usuarios.
   */
  protected function buildUserQuery(FormStateInterface $form_state)
  {
    $db = Database::getConnection();

    // Consulta principal a la tabla de usuarios.
    $query = $db->select('whatsapp_controller_functions_michelob_corona_bot_user', 'u');
    $query->fields(
      'u',
      [
        'id',
        'phone',
        'name',
        'lastname',
        'email',
        'gender',
        'city',
        'origin_record',
        'created_at',
        'is_blocked'
      ]
    );

    // Subconsulta para total de premios.
    $query->addExpression('(SELECT COUNT(*) FROM {michelob_corona_bot_winner} w WHERE w.user_id = u.id)', 'total_prizes');

    // Subconsulta para total de trivias
    // Suponemos que si hay un registro en la tabla de trivias, la intentó responder.
    $query->addExpression('(SELECT COUNT(*) FROM {michelob_corona_bot_trivia} t WHERE t.user_id = u.id)', 'total_trivias');

    // Filtro por teléfono.
    $phone_filter = $form_state->getValue('phone_filter');
    if (!empty($phone_filter)) {
      $query->condition('u.phone', '%' . $db->escapeLike($phone_filter) . '%', 'LIKE');
    }

    // Filtro por fecha desde (considerar que created_at es TIMESTAMP)
    $date_from = $form_state->getValue('date_from');
    if (!empty($date_from)) {
      $query->condition('u.created_at', $date_from . ' 00:00:00', '>=');
    }

    // Filtro por fecha hasta.
    $date_to = $form_state->getValue('date_to');
    if (!empty($date_to)) {
      $query->condition('u.created_at', $date_to . ' 23:59:59', '<=');
    }

    // Ordenamiento por defecto (más recientes primero)
    $query->orderBy('u.id', 'DESC');

    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state)
  {
    $trigger = $form_state->getTriggeringElement();

    if ($trigger['#name'] === 'filter') {
      $this->messenger()->addStatus($this->t('Filtros aplicados.'));
      $form_state->setRebuild();
    }
    elseif ($trigger['#name'] === 'reset') {
      $form_state->setValue('phone_filter', '');
      $form_state->setValue('date_from', '');
      $form_state->setValue('date_to', '');

      // Asegurarse de limpiar los valores ingresados por el usuario.
      $user_input = $form_state->getUserInput();
      unset($user_input['phone_filter'], $user_input['date_from'], $user_input['date_to']);
      $form_state->setUserInput($user_input);

      $this->messenger()->addStatus($this->t('Filtros limpiados.'));
      $form_state->setRebuild();
    }
  }

  /**
   * Cambia el estado bloqueado/desbloqueado de un usuario.
   */
  public function toggleBlockUser(array &$form, FormStateInterface $form_state)
  {
    $trigger = $form_state->getTriggeringElement();
    $user_id = $trigger['#attributes']['data-user-id'] ?? NULL;

    if ($user_id) {
      $db = Database::getConnection();
      $user = $db->select('whatsapp_controller_functions_michelob_corona_bot_user', 'u')
        ->fields('u', ['is_blocked'])
        ->condition('id', $user_id)
        ->execute()
        ->fetchObject();

      if ($user) {
        $new_status = empty($user->is_blocked) ? 1 : 0;
        $db->update('whatsapp_controller_functions_michelob_corona_bot_user')
          ->fields(['is_blocked' => $new_status])
          ->condition('id', $user_id)
          ->execute();

        $action = $new_status ? 'bloqueado' : 'desbloqueado';
        $this->messenger()->addStatus($this->t('El usuario con ID @id ha sido @action exitosamente.', [
          '@id' => $user_id,
          '@action' => $action
        ]));
      }
    }
  }

  /**
   * Exporta a CSV.
   */
  public function exportToCsv(array &$form, FormStateInterface $form_state)
  {
    $query = $this->buildUserQuery($form_state);
    $results = $query->execute()->fetchAll();

    $filename = 'usuarios_bot_' . date('Y-m-d_H-i-s') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    // BOM UTF-8.
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    fputcsv($output, [
      'ID',
      'Teléfono',
      'Nombre',
      'Apellido',
      'Email',
      'Género',
      'Ciudad',
      'Origen',
      'Premios Ganados',
      'Trivias Respondidas',
      'Fecha Registro',
    ]);

    foreach ($results as $user) {
      fputcsv($output, [
        $user->id,
        $user->phone,
        $user->name ?: '',
        $user->lastname ?: '',
        $user->email ?: '',
        $user->gender ?: '',
        $user->city ?: '',
        $user->origin_record ?: '',
        $user->total_prizes ?? 0,
        $user->total_trivias ?? 0,
        $user->created_at,
      ]);
    }

    fclose($output);
    exit();
  }

  /**
   * Exporta a XLSX.
   */
  public function exportToXlsx(array &$form, FormStateInterface $form_state)
  {
    if (!class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
      $this->messenger()->addError($this->t('PhpSpreadsheet no está instalado. Use exportación CSV.'));
      $form_state->setRebuild();
      return;
    }

    $query = $this->buildUserQuery($form_state);
    $results = $query->execute()->fetchAll();

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Usuarios Bot');

    $headers = [
      'ID',
      'Teléfono',
      'Nombre',
      'Apellido',
      'Email',
      'Género',
      'Ciudad',
      'Origen',
      'Premios Ganados',
      'Trivias Respondidas',
      'Fecha Registro',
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

    $row = 2;
    foreach ($results as $user) {
      $sheet->setCellValue('A' . $row, $user->id);
      $sheet->setCellValueExplicit('B' . $row, $user->phone, DataType::TYPE_STRING);
      $sheet->setCellValue('C' . $row, $user->name ?: '');
      $sheet->setCellValue('D' . $row, $user->lastname ?: '');
      $sheet->setCellValue('E' . $row, $user->email ?: '');
      $sheet->setCellValue('F' . $row, $user->gender ?: '');
      $sheet->setCellValue('G' . $row, $user->city ?: '');
      $sheet->setCellValue('H' . $row, $user->origin_record ?: '');
      $sheet->setCellValue('I' . $row, $user->total_prizes ?? 0);
      $sheet->setCellValue('J' . $row, $user->total_trivias ?? 0);
      $sheet->setCellValue('K' . $row, $user->created_at);
      $row++;
    }

    foreach (range('A', 'K') as $columnID) {
      $sheet->getColumnDimension($columnID)->setAutoSize(TRUE);
    }

    $filename = 'usuarios_bot_' . date('Y-m-d_H-i-s') . '.xlsx';

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit();
  }

}
