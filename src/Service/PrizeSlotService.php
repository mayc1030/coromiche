<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

use Drupal\Core\Database\Connection;

/**
 * Servicio para gestión de franjas horarias de premios.
 *
 * Maneja franjas recurrentes (diarias, semanales) y fechas específicas.
 * Incluye validación de solapamiento entre franjas.
 */
class PrizeSlotService {

  const TABLE = 'michelob_corona_bot_prize_slot';

  /**
   * Database connection service.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  /**
   * Constructor.
   *
   * @param \Drupal\Core\Database\Connection $database
   *   Database connection.
   */
  public function __construct(Connection $database)
  {
    $this->database = $database;
  }

  /**
   * Obtiene todas las franjas de un premio.
   *
   * @param int $prizeId
   *   ID del premio.
   *
   * @return array
   *   Array de objetos de franjas.
   */
  public function getSlotsByPrize($prizeId)
  {
    try {
      return $this->database->select(self::TABLE, 's')
        ->fields('s')
        ->condition('prize_id', $prizeId)
        ->condition('active', 1)
        ->orderBy('recurrence_type', 'ASC')
        ->orderBy('start_time', 'ASC')
        ->execute()
        ->fetchAll();
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al obtener franjas del premio @id: @error', [
        '@id' => $prizeId,
        '@error' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Crea una nueva franja horaria.
   *
   * @param array $data
   *   Datos de la franja:
   *   - prize_id: ID del premio (requerido).
   *   - recurrence_type: 'daily', 'weekly', 'specific_date'.
   *   - day_of_week: Día de la semana (para weekly).
   *   - specific_date: Fecha específica YYYY-MM-DD (para specific_date).
   *   - start_time: Hora de inicio HH:MM:SS (requerido).
   *   - end_time: Hora de fin HH:MM:SS (requerido).
   *   - active: Estado activo (1) o inactivo (0).
   *
   * @return int|false
   *   ID de la franja creada o FALSE si falla.
   */
  public function createSlot(array $data)
  {
    try {
      // Validaciones básicas.
      if (empty($data['prize_id']) || empty($data['start_time']) || empty($data['end_time'])) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('Datos inválidos para crear franja.');
        return FALSE;
      }

      // Valores por defecto.
      if (!isset($data['active'])) {
        $data['active'] = 1;
      }

      if (!isset($data['recurrence_type'])) {
        $data['recurrence_type'] = 'specific_date';
      }

      // Validar hora fin > hora inicio.
      if ($data['start_time'] >= $data['end_time']) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('Hora de fin debe ser mayor que hora de inicio.');
        return FALSE;
      }

      $id = $this->database->insert(self::TABLE)
        ->fields([
          'prize_id' => $data['prize_id'],
          'day_of_week' => $data['day_of_week'] ?? NULL,
          'specific_date' => $data['specific_date'] ?? NULL,
          'start_time' => $data['start_time'],
          'end_time' => $data['end_time'],
          'recurrence_type' => $data['recurrence_type'],
          'active' => $data['active'],
        ])
        ->execute();

      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Franja horaria creada: ID @id para premio @prize', [
        '@id' => $id,
        '@prize' => $data['prize_id'],
      ]);

      return $id;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al crear franja: @error', [
        '@error' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Actualiza una franja horaria existente.
   *
   * @param int $id
   *   ID de la franja a actualizar.
   * @param array $data
   *   Datos a actualizar.
   *
   * @return bool
   *   TRUE si se actualizó correctamente, FALSE en caso contrario.
   */
  public function updateSlot($id, array $data)
  {
    try {
      $updateFields = [];

      if (isset($data['day_of_week'])) {
        $updateFields['day_of_week'] = $data['day_of_week'];
      }

      if (isset($data['specific_date'])) {
        $updateFields['specific_date'] = $data['specific_date'];
      }

      if (isset($data['start_time'])) {
        $updateFields['start_time'] = $data['start_time'];
      }

      if (isset($data['end_time'])) {
        $updateFields['end_time'] = $data['end_time'];
      }

      if (isset($data['recurrence_type'])) {
        $updateFields['recurrence_type'] = $data['recurrence_type'];
      }

      if (isset($data['active'])) {
        $updateFields['active'] = $data['active'];
      }

      if (empty($updateFields)) {
        return TRUE;
      }

      $this->database->update(self::TABLE)
        ->fields($updateFields)
        ->condition('id', $id)
        ->execute();

      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Franja horaria actualizada: ID @id', ['@id' => $id]);

      return TRUE;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al actualizar franja ID @id: @error', [
        '@id' => $id,
        '@error' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Elimina una franja horaria (soft delete).
   *
   * @param int $id
   *   ID de la franja a eliminar.
   *
   * @return bool
   *   TRUE si se eliminó correctamente, FALSE en caso contrario.
   */
  public function deleteSlot($id)
  {
    try {
      $this->database->update(self::TABLE)
        ->fields(['active' => 0])
        ->condition('id', $id)
        ->execute();

      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Franja eliminada (soft delete): ID @id', ['@id' => $id]);

      return TRUE;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al eliminar franja ID @id: @error', [
        '@id' => $id,
        '@error' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Valida que una franja no se solape con otras franjas existentes.
   *
   * Reglas de validación:
   * - Franjas 'daily' se solapan con cualquier otra 'daily' en las mismas horas.
   * - Franjas 'weekly' se solapan con otras 'weekly' del mismo día en las mismas horas.
   * - Franjas 'specific_date' se solapan con otras 'specific_date' de la misma fecha en las mismas horas.
   * - Franjas 'daily' se solapan con TODAS las demás franjas (weekly y specific_date) si las horas coinciden.
   *
   * @param array $slotData
   *   Datos de la franja a validar:
   *   - recurrence_type: 'daily', 'weekly', 'specific_date'.
   *   - day_of_week: Día (para weekly).
   *   - specific_date: Fecha (para specific_date).
   *   - start_time: Hora de inicio.
   *   - end_time: Hora de fin.
   *   - prize_id: ID del premio (para incluirlo en el mensaje de error).
   * @param int|null $excludeSlotId
   *   ID de franja a excluir de la validación (para ediciones).
   *
   * @return array
   *   ['valid' => bool, 'conflicts' => array].
   *   Si valid=FALSE, conflicts contendrá array de franjas en conflicto.
   */
  public function validateOverlap(array $slotData, $excludeSlotId = NULL)
  {
    try {
      $conflicts = [];
      $recurrenceType = $slotData['recurrence_type'];
      $dayOfWeek = $slotData['day_of_week'] ?? NULL;
      $specificDate = $slotData['specific_date'] ?? NULL;
      $startTime = $slotData['start_time'];
      $endTime = $slotData['end_time'];

      // Los premios CONSOLACION y DEFAULT pueden solaparse con cualquier franja.
      if (!empty($slotData['prize_id'])) {
        $prizeType = $this->database->select('michelob_corona_bot_prize', 'p')
          ->fields('p', ['prize_type'])
          ->condition('id', $slotData['prize_id'])
          ->execute()
          ->fetchField();

        if ($prizeType === 'consolacion' || $prizeType === 'default' || $prizeType === 'boletos_partidos') {
          return ['valid' => TRUE, 'conflicts' => []];
        }
      }

      // Obtener todas las franjas activas (excepto la que estamos editando).
      $query = $this->database->select(self::TABLE, 's')
        ->fields('s')
        ->condition('active', 1);

      if ($excludeSlotId) {
        $query->condition('id', $excludeSlotId, '!=');
      }

      $existingSlots = $query->execute()->fetchAll();

      foreach ($existingSlots as $slot) {
        // Ignorar franjas de premios CONSOLACION y DEFAULT al evaluar conflictos.
        $existingPrizeType = $this->database->select('michelob_corona_bot_prize', 'p')
          ->fields('p', ['prize_type'])
          ->condition('id', $slot->prize_id)
          ->execute()
          ->fetchField();

        if ($existingPrizeType === 'consolacion' || $existingPrizeType === 'default' || $existingPrizeType === 'boletos_partidos') {
          continue;
        }

        $overlap = FALSE;

        // Caso 1: Franja nueva es 'daily' - se solapa con TODO.
        if ($recurrenceType === 'daily') {
          $overlap = $this->checkTimeOverlap($startTime, $endTime, $slot->start_time, $slot->end_time);
        }
        // Caso 2: Franja nueva es 'weekly'.
        elseif ($recurrenceType === 'weekly') {
          // Se solapa con 'daily' si las horas coinciden.
          if ($slot->recurrence_type === 'daily') {
            $overlap = $this->checkTimeOverlap($startTime, $endTime, $slot->start_time, $slot->end_time);
          }
          // Se solapa con otra 'weekly' del mismo día si las horas coinciden.
          elseif ($slot->recurrence_type === 'weekly' && $slot->day_of_week === $dayOfWeek) {
            $overlap = $this->checkTimeOverlap($startTime, $endTime, $slot->start_time, $slot->end_time);
          }
        }
        // Caso 3: Franja nueva es 'specific_date'.
        elseif ($recurrenceType === 'specific_date') {
          // Se solapa con 'daily' si las horas coinciden.
          if ($slot->recurrence_type === 'daily') {
            $overlap = $this->checkTimeOverlap($startTime, $endTime, $slot->start_time, $slot->end_time);
          }
          // Se solapa con 'weekly' si la fecha específica cae en ese día y las horas coinciden.
          elseif ($slot->recurrence_type === 'weekly') {
            $dateObj = new \DateTime($specificDate);
            $dayName = $this->getDayNameInSpanish($dateObj->format('N'));
            if ($slot->day_of_week === $dayName) {
              $overlap = $this->checkTimeOverlap($startTime, $endTime, $slot->start_time, $slot->end_time);
            }
          }
          // Se solapa con otra 'specific_date' de la misma fecha si las horas coinciden.
          elseif ($slot->recurrence_type === 'specific_date' && $slot->specific_date === $specificDate) {
            $overlap = $this->checkTimeOverlap($startTime, $endTime, $slot->start_time, $slot->end_time);
          }
        }

        if ($overlap) {
          $conflicts[] = $slot;
        }
      }

      if (!empty($conflicts)) {
        return [
          'valid' => FALSE,
          'conflicts' => $conflicts,
        ];
      }

      return [
        'valid' => TRUE,
        'conflicts' => [],
      ];
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al validar solapamiento: @error', [
        '@error' => $e->getMessage(),
      ]);
      return [
        'valid' => FALSE,
        'conflicts' => [],
      ];
    }
  }

  /**
   * Verifica si dos rangos de tiempo se solapan.
   *
   * @param string $start1
   *   Hora de inicio del rango 1 (HH:MM:SS).
   * @param string $end1
   *   Hora de fin del rango 1 (HH:MM:SS).
   * @param string $start2
   *   Hora de inicio del rango 2 (HH:MM:SS).
   * @param string $end2
   *   Hora de fin del rango 2 (HH:MM:SS).
   *
   * @return bool
   *   TRUE si se solapan, FALSE en caso contrario.
   */
  protected function checkTimeOverlap($start1, $end1, $start2, $end2)
  {
    // Dos rangos se solapan si:
    // inicio1 < fin2 Y fin1 > inicio2.
    return ($start1 < $end2 && $end1 > $start2);
  }

  /**
   * Obtiene el nombre del día en español a partir del número ISO.
   *
   * @param int $dayNumber
   *   Número del día (1=lunes, 7=domingo).
   *
   * @return string
   *   Nombre del día en español.
   */
  protected function getDayNameInSpanish($dayNumber)
  {
    $days = [
      1 => 'lunes',
      2 => 'martes',
      3 => 'miércoles',
      4 => 'jueves',
      5 => 'viernes',
      6 => 'sábado',
      7 => 'domingo',
    ];
    return $days[$dayNumber] ?? '';
  }

  /**
   * Obtiene franjas activas en un momento específico.
   *
   * @param \DateTime $datetime
   *   Fecha y hora a verificar.
   *
   * @return array
   *   Array de objetos de franjas activas.
   */
  public function getActiveSlotsByDatetime(\DateTime $datetime)
  {
    try {
      $dayOfWeek = $this->getDayNameInSpanish($datetime->format('N'));
      $specificDate = $datetime->format('Y-m-d');
      $time = $datetime->format('H:i:s');

      $query = $this->database->select(self::TABLE, 's')
        ->fields('s')
        ->condition('active', 1);

      // Condiciones OR: daily, weekly del día, o specific_date de la fecha.
      $orGroup = $query->orConditionGroup()
        ->condition('recurrence_type', 'daily')
        ->condition(
        $query->andConditionGroup()
          ->condition('recurrence_type', 'weekly')
          ->condition('day_of_week', $dayOfWeek)
      )
        ->condition(
        $query->andConditionGroup()
          ->condition('recurrence_type', 'specific_date')
          ->condition('specific_date', $specificDate)
      );

      $query->condition($orGroup);

      // Filtrar por rango de horas.
      $query->condition('start_time', $time, '<=');
      $query->condition('end_time', $time, '>');

      return $query->execute()->fetchAll();
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al obtener franjas activas: @error', [
        '@error' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Verifica si un premio está disponible en este momento.
   *
   * @param int $prizeId
   *   ID del premio.
   *
   * @return bool
   *   TRUE si está disponible ahora, FALSE en caso contrario.
   */
  public function isPrizeAvailableNow($prizeId)
  {
    $now = new \DateTime('now', new \DateTimeZone('America/Santo_Domingo'));
    $activeSlots = $this->getActiveSlotsByDatetime($now);

    foreach ($activeSlots as $slot) {
      if ($slot->prize_id == $prizeId) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
