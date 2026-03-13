<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

use Drupal\Core\Database\Connection;

/**
 * Servicio para gestión de premios del chatbot Michelob Corona.
 *
 * Maneja inventario (stock) y operaciones CRUD de premios.
 */
class PrizeService {

  const TABLE = 'michelob_corona_bot_prize';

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
   * Obtiene todos los premios.
   *
   * @param bool $activeOnly
   *   Si TRUE, solo obtiene premios activos.
   *
   * @return array
   *   Array de objetos de premios.
   */
  public function getAllPrizes($activeOnly = FALSE)
  {
    try {
      $query = $this->database->select(self::TABLE, 'p')
        ->fields('p')
        ->orderBy('name', 'ASC');

      if ($activeOnly) {
        $query->condition('active', 1);
      }

      return $query->execute()->fetchAll();
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al obtener premios: @error', [
        '@error' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Obtiene un premio por ID.
   *
   * @param int $id
   *   ID del premio.
   *
   * @return object|null
   *   Objeto del premio o NULL si no existe.
   */
  public function getPrizeById($id)
  {
    try {
      return $this->database->select(self::TABLE, 'p')
        ->fields('p')
        ->condition('id', $id)
        ->execute()
        ->fetch();
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al obtener premio ID @id: @error', [
        '@id' => $id,
        '@error' => $e->getMessage(),
      ]);
      return NULL;
    }
  }

  /**
   * Crea un nuevo premio.
   *
   * @param array $data
   *   Datos del premio:
   *   - name: Nombre del premio (requerido).
   *   - description: Descripción del premio.
   *   - stock: Cantidad total de stock (requerido).
   *   - active: Estado activo (1) o inactivo (0).
   *
   * @return int|false
   *   ID del premio creado o FALSE si falla.
   */
  public function createPrize(array $data)
  {
    try {
      // Validaciones básicas.
      if (empty($data['name']) || !isset($data['stock']) || $data['stock'] < 0) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('Datos inválidos para crear premio.');
        return FALSE;
      }

      // Inicializar stock_available igual a stock.
      $data['stock_available'] = $data['stock'];

      // Valores por defecto.
      if (!isset($data['active'])) {
        $data['active'] = 1;
      }
      if (!isset($data['max_wins_per_user']) || $data['max_wins_per_user'] < 1) {
        $data['max_wins_per_user'] = 1;
      }

      $id = $this->database->insert(self::TABLE)
        ->fields([
          'name' => $data['name'],
          'description' => $data['description'] ?? '',
          'bot_display_text' => $data['bot_display_text'] ?? '',
          'stock' => $data['stock'],
          'stock_available' => $data['stock_available'],
          'active' => $data['active'],
          'max_wins_per_user' => $data['max_wins_per_user'],
          'prize_type' => $data['prize_type'] ?? '',
          'prize_category' => $data['prize_category'] ?? '',
          'postal_code_mode' => $data['postal_code_mode'] ?? 'all',
        ])
        ->execute();

      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Premio creado: @name (ID: @id)', [
        '@name' => $data['name'],
        '@id' => $id,
      ]);

      return $id;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al crear premio: @error', [
        '@error' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Actualiza un premio existente.
   *
   * @param int $id
   *   ID del premio a actualizar.
   * @param array $data
   *   Datos a actualizar.
   *
   * @return bool
   *   TRUE si se actualizó correctamente, FALSE en caso contrario.
   */
  public function updatePrize($id, array $data)
  {
    try {
      $prize = $this->getPrizeById($id);
      if (!$prize) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('Premio ID @id no existe.', ['@id' => $id]);
        return FALSE;
      }

      $updateFields = [];

      if (isset($data['name'])) {
        $updateFields['name'] = $data['name'];
      }

      if (isset($data['description'])) {
        $updateFields['description'] = $data['description'];
      }

      if (array_key_exists('bot_display_text', $data)) {
        $updateFields['bot_display_text'] = $data['bot_display_text'] ?? '';
      }

      if (isset($data['stock']) && $data['stock'] >= 0) {
        // Si se actualiza el stock, recalcular stock_available.
        $difference = $data['stock'] - $prize->stock;
        $updateFields['stock'] = $data['stock'];
        $updateFields['stock_available'] = max(0, $prize->stock_available + $difference);
      }

      if (isset($data['active'])) {
        $updateFields['active'] = $data['active'];
      }

      if (isset($data['max_wins_per_user'])) {
        $updateFields['max_wins_per_user'] = max(1, (int) $data['max_wins_per_user']);
      }

      if (array_key_exists('prize_type', $data)) {
        $updateFields['prize_type'] = $data['prize_type'] ?? '';
      }

      if (array_key_exists('prize_category', $data)) {
        $updateFields['prize_category'] = $data['prize_category'] ?? '';
      }

      if (array_key_exists('postal_code_mode', $data)) {
        $updateFields['postal_code_mode'] = $data['postal_code_mode'] ?? 'all';
      }

      if (empty($updateFields)) {
        return TRUE;
      }

      $this->database->update(self::TABLE)
        ->fields($updateFields)
        ->condition('id', $id)
        ->execute();

      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Premio actualizado: ID @id', ['@id' => $id]);

      return TRUE;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al actualizar premio ID @id: @error', [
        '@id' => $id,
        '@error' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Elimina un premio (soft delete: marca como inactivo).
   *
   * @param int $id
   *   ID del premio a eliminar.
   *
   * @return bool
   *   TRUE si se eliminó correctamente, FALSE en caso contrario.
   */
  public function deletePrize($id)
  {
    $transaction = $this->database->startTransaction();
    try {
      // 1. Eliminar franjas horarias asociadas.
      $this->database->delete('michelob_corona_bot_prize_slot')
        ->condition('prize_id', $id)
        ->execute();

      // 2. Eliminar códigos postales asociados.
      $this->database->delete('michelob_corona_bot_prize_postal_code')
        ->condition('prize_id', $id)
        ->execute();

      // 2. Eliminar el premio.
      $this->database->delete(self::TABLE)
        ->condition('id', $id)
        ->execute();

      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Premio y franjas eliminados permanentemente: ID @id', ['@id' => $id]);

      return TRUE;
    }
    catch (\Exception $e) {
      $transaction->rollBack();
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al eliminar premio ID @id: @error', [
        '@id' => $id,
        '@error' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Reduce el stock disponible de un premio.
   *
   * @param int $prizeId
   *   ID del premio.
   * @param int $quantity
   *   Cantidad a reducir.
   *
   * @return bool
   *   TRUE si se redujo correctamente, FALSE en caso contrario.
   */
  public function decreaseStock($prizeId, $quantity = 1)
  {
    try {
      $prize = $this->getPrizeById($prizeId);

      if (!$prize) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('Premio ID @id no existe.', ['@id' => $prizeId]);
        return FALSE;
      }

      if ($prize->stock_available < $quantity) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('Stock insuficiente para premio ID @id.', ['@id' => $prizeId]);
        return FALSE;
      }

      $this->database->update(self::TABLE)
        ->expression('stock_available', 'stock_available - :quantity', [':quantity' => $quantity])
        ->condition('id', $prizeId)
        ->execute();

      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->info('Stock reducido en @qty para premio ID @id', [
        '@qty' => $quantity,
        '@id' => $prizeId,
      ]);

      return TRUE;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al reducir stock del premio ID @id: @error', [
        '@id' => $prizeId,
        '@error' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

  /**
   * Obtiene premios disponibles en un momento específico.
   *
   * Usa el servicio de franjas horarias para determinar disponibilidad.
   *
   * @param \DateTime $datetime
   *   Fecha y hora a verificar.
   *
   * @return array
   *   Array de IDs de premios disponibles.
   */
  public function getPrizesByTimeSlot(\DateTime $datetime)
  {
    $slotService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.prize_slot');
    $activeSlots = $slotService->getActiveSlotsByDatetime($datetime);

    $prizeIds = [];
    foreach ($activeSlots as $slot) {
      if (!in_array($slot->prize_id, $prizeIds)) {
        $prizeIds[] = $slot->prize_id;
      }
    }

    return $prizeIds;
  }

  /**
   * Obtiene los IDs de códigos postales asociados a un premio.
   *
   * @param int $prizeId
   *   ID del premio.
   *
   * @return array
   *   Array de postal_code_id.
   */
  public function getPostalCodesByPrize($prizeId)
  {
    try {
      return $this->database->select('michelob_corona_bot_prize_postal_code', 'ppc')
        ->fields('ppc', ['postal_code_id'])
        ->condition('prize_id', $prizeId)
        ->execute()
        ->fetchCol();
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al obtener CPs del premio @id: @error', [
        '@id' => $prizeId,
        '@error' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Sincroniza los códigos postales asociados a un premio.
   *
   * @param int $prizeId
   *   ID del premio.
   * @param array $postalCodeIds
   *   Array de IDs de códigos postales a asociar.
   */
  public function savePostalCodes($prizeId, array $postalCodeIds)
  {
    try {
      // Eliminar asociaciones existentes.
      $this->database->delete('michelob_corona_bot_prize_postal_code')
        ->condition('prize_id', $prizeId)
        ->execute();

      // Insertar nuevas asociaciones.
      foreach ($postalCodeIds as $pcId) {
        $this->database->insert('michelob_corona_bot_prize_postal_code')
          ->fields([
            'prize_id' => $prizeId,
            'postal_code_id' => (int) $pcId,
          ])
          ->execute();
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al guardar CPs del premio @id: @error', [
        '@id' => $prizeId,
        '@error' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Obtiene todos los códigos postales agrupados por ciudad.
   *
   * @return array
   *   Array con estructura: [city_name => [postal_code_id => postal_code, ...], ...]
   */
  public function getAllPostalCodesGroupedByCity()
  {
    try {
      $query = $this->database->select('michelob_corona_bot_postal_code', 'p');
      $query->join('michelob_corona_bot_city', 'c', 'c.id = p.city_id');
      $query->fields('p', ['id', 'postal_code']);
      $query->addField('c', 'name', 'city_name');
      $query->orderBy('c.name');
      $query->orderBy('p.postal_code');

      $results = $query->execute()->fetchAll();

      $grouped = [];
      foreach ($results as $row) {
        $grouped[$row->city_name][$row->id] = $row->postal_code;
      }

      return $grouped;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error al obtener CPs agrupados: @error', [
        '@error' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Evalúa y determina el premio para un usuario.
   *
   * Retornos:
   * - 1: Error / NO ganó Trivia fallida
   * - 2: Ganó premio Sixpack o Premio Fuerte(mega,boletos,club tada, premio_leyenda), Respondio bien a trivia (Primera vez o inventario alto valor)
   * - 3: Ganó premio Consolación porque no Hay premios fuertes(Stok,Franja,Cobertura), Respondio bien a trivia (SÍ tiene Cobertura en TADA)
   * - 4: No ganó premio, Respondio bien a trivia (NO tiene Cobertura en TADA)
   *
   * @param int $userId
   *   ID del usuario.
   *
   * @return array
   *   Array con estructura de respuesta.
   */
  public function evaluatePrizeForUsers($userId)
  {
    $response = [
      'response' => 1,
      'premio' => [],
    ];

    try {
      // 0. JIT Expiración general de premios para asegurar disponibilidad de stock y limpieza.
      $this->expirePendingPrizes($userId);

      // 1. VALIDACIÓN DE USUARIO Y TRIVIA (Response 1)
      $user = $this->database->select('whatsapp_controller_functions_michelob_corona_bot_user', 'u')
        ->fields('u')
        ->condition('id', $userId)
        ->execute()
        ->fetch();

      if (!$user) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('evaluatePrizeForUsers: Usuario ID @id no encontrado.', ['@id' => $userId]);
        return $response;
      }

      // Si el registro proviene de API, se permite info_completed = 0.
      if ($user->origin_record !== 'api' && empty($user->info_completed)) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('evaluatePrizeForUsers: Usuario ID @id incompleto y no proviene de api.', ['@id' => $userId]);
        return $response;
      }

      $lastRegistry = $this->database->select('michelob_corona_bot_code_registry', 'r')
        ->fields('r')
        ->condition('user_id', $userId)
        ->orderBy('created_at', 'DESC')
        ->range(0, 1)
        ->execute()
        ->fetch();

      if (!$lastRegistry || $lastRegistry->trivia_status != 2) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('evaluatePrizeForUsers: Usuario ID @id no ha respondido trivia.', ['@id' => $userId]);
        return $response;
      }

      $isTriviaCorrect = (bool) $this->database->select('michelob_corona_bot_trivia', 't')
        ->fields('t', ['is_correct'])
        ->condition('code_registry_id', $lastRegistry->id)
        ->execute()
        ->fetchField();

      $userCity = $user->city;
      $userPostalCode = $user->postal_code;

      // Contar participaciones *con trivia correcta* en el historial.
      $query = $this->database->select('michelob_corona_bot_code_registry', 'r');
      $query->join('michelob_corona_bot_trivia', 't', 'r.id = t.code_registry_id');
      $query->condition('r.user_id', $userId);
      $query->condition('t.is_correct', 1);

      $correctTriviaCount = $query->countQuery()->execute()->fetchField();

      if (!$isTriviaCorrect) {
        // Response 1: Trivia fallida.
        // Loggear intento fallido de trivia.
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
          ->info('evaluatePrizeForUsers: Usuario ID @id respondió trivia incorrectamente. Total aciertos previos: @count',
           ['@id' => $userId, '@count' => $correctTriviaCount]);
        return $response;
      }

      // 2. PRIMERA VEZ QUE ACIERTA LA TRIVIA (Response 2 - Premios DEFAULT)
      // Si $correctTriviaCount es 1 (incluyendo el acierto actual que ya está en DB), es su primer acierto.
      if ($correctTriviaCount == 1) {
        $defaultPrizes = $this->findAvailableDefaultPrizes($userCity, $userPostalCode);

        $coverageCache = [];

        if (!empty($defaultPrizes)) {
          $premioData = [];
          foreach ($defaultPrizes as $prize) {
            $category = $prize->prize_category;
            $categoryLower = strtolower($category);

            if (!isset($coverageCache[$categoryLower])) {
              $coverageCache[$categoryLower] = $this->hasCategoryCoverage($userPostalCode, $categoryLower);
            }
            // Si el premio requiere una categoría y el usuario no tiene cobertura en ella, lo omitimos.
            if (!$coverageCache[$categoryLower]) {
              continue;
            }

            $premioData[] = [
              'prize_id' => $prize->id,
              'name' => $prize->name,
              'type' => $prize->prize_type ?: strtolower($category),
              'category' => $category,
              'bot_display_text' => $prize->bot_display_text ?? '',
            ];
          }

          if (!empty($premioData)) {
            // Premio default ganado por responder trivia correctamente por primera vez, sin importar cobertura (si el premio tiene categoría, se valida, si no la tiene se otorga igual).
            return [

              'response' => 2,
              'type' => 'default',
              'premio' => $premioData,
              'title' => $premioData[0]['name'] ?? NULL,
            ];
          }
          return [
            'response' => 8,
            'type' => 'default',
            'premio' => [],
          ];

        }
      }

      // 3. SEGUNDA VEZ O MÁS (Response 2 - Premio Inventario)
      // Buscar premio de tipo mega, boletos, club tada, premio_leyenda. Reutilizando la búsqueda por franja horaria.
      $activeTimeSlotPrizeIds = $this->getPrizesByTimeSlot(new \DateTime());

      if (!empty($activeTimeSlotPrizeIds)) {

        $highValuePrize = $this->findSpecificInventoryPrize($activeTimeSlotPrizeIds, $userCity, $userPostalCode);

        if ($highValuePrize) {
          // Si el premio es premio_leyenda, validar elegibilidad del usuario.
          if ($highValuePrize->prize_type === 'premio_leyenda') {
            /** @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\GrandPrizeChallengeService $grandPrizeService */
            $grandPrizeService = \Drupal::service('whatsapp_controller_functions_michelob_corona_bot.grand_prize_challenge');

            // VALIDACIÓN: Verificar si el usuario ya ganó un premio de tipo premio_leyenda anteriormente.
            $alreadyWonLeyenda = $this->hasUserWonPrizeType($userId, 'premio_leyenda');

            if ($alreadyWonLeyenda || !$grandPrizeService->isEligibleForGrandPrize($userId)) {
              // No es elegible para premio_leyenda o ya lo ganó, saltar al flujo de consolación.
              \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
                ->info('evaluatePrizeForUsers: Usuario ID @id ya ganó un premio_leyenda o no es elegible. Se evalúa consolación.', ['@id' => $userId]);
            }
            else {
              // Es elegible y no lo ha ganado: asignar premio_leyenda.
              $this->decreaseStock($highValuePrize->id);
              $this->saveWinner($userId, $highValuePrize->id, $lastRegistry->id);
              return [
                'response' => 6,
                'type' => $highValuePrize->prize_type,
                'title' => $highValuePrize->name,
                'premio' => [
                  [
                    'prize_id' => $highValuePrize->id,
                    'name' => $highValuePrize->name,
                    'type' => $highValuePrize->prize_type,
                    'bot_display_text' => $highValuePrize->bot_display_text ?? '',
                  ]
                ],
              ];
            }
          }
          else {
            // Otros tipos de premio de alto valor (mega, boletos, club_tada).
            $this->decreaseStock($highValuePrize->id);
            $this->saveWinner($userId, $highValuePrize->id, $lastRegistry->id);
            $response = 1;
            switch ($highValuePrize->prize_type) {
              case 'mega':
                $response = 3;
                break;

              case 'boletos_partidos':
                $response = 4;
                break;

              case 'club_tada':
                $response = 5;
                break;

              default:
                $response = 1;
                break;
            }
            return [
              'response' => $response,
              'type' => $highValuePrize->prize_type,
              'title' => $highValuePrize->name,
              'premio' => [
                [
                  'prize_id' => $highValuePrize->id,
                  'name' => $highValuePrize->name,
                  'type' => $highValuePrize->prize_type,
                  'bot_display_text' => $highValuePrize->bot_display_text ?? '',
                ]
              ],
            ];
          }
        }
      }

      // 4. VERIFICAR COBERTURA TADA PARA CONSOLACIÓN O FALLO
      $hasTada = $this->hasCategoryCoverage($userPostalCode, 'tada');

      if ($hasTada) {
        // RESPONSE 3: Consolación (Sí tiene TADA)
        $consolationPrize = $this->findAvailablePrize('consolacion', $userCity, $userPostalCode);

        if ($consolationPrize) {
          $this->decreaseStock($consolationPrize->id);
          $this->saveWinner($userId, $consolationPrize->id, $lastRegistry->id);
          return [
            'response' => 7,
            'title' => $consolationPrize->name,
            'type' => 'consolacion',
            'premio' => [
              [
                'prize_id' => $consolationPrize->id,
                'name' => $consolationPrize->name,
                'type' => 'consolacion',
                'bot_display_text' => $consolationPrize->bot_display_text ?? '',
              ]
            ],
          ];
        }
      }
      return [
        'response' => 8,
        'premio' => [],
      ];

    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error en evaluatePrizeForUsers: @e', ['@e' => $e->getMessage()]);
      return $response;
    }
  }

  /**
   * Verifica si un usuario ya ha ganado un premio de un tipo específico.
   *
   * @param int $userId
   *   ID del usuario.
   * @param string $prizeType
   *   Tipo de premio (slug).
   *
   * @return bool
   *   TRUE si ya lo ha ganado, FALSE en caso contrario.
   */
  public function hasUserWonPrizeType($userId, $prizeType) {
    try {
      $count = $this->database->select('michelob_corona_bot_winner', 'w')
        ->condition('user_id', $userId)
        ->condition('prize_type', $prizeType)
        ->countQuery()
        ->execute()
        ->fetchField();

      return (int) $count > 0;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error en hasUserWonPrizeType: @e', ['@e' => $e->getMessage()]);
      return FALSE;
    }
  }

  /**
   * Verifica si el código postal tiene cobertura para una categoría específica (ej. 'TADA', 'MODELORAMA', 'OXXO').
   *
   * @param string $postalCode
   *   El código postal del usuario.
   * @param string $categoryName
   *   El nombre de la categoría (se valida convirtiéndolo a minúsculas).
   *
   * @return bool
   *   TRUE si tiene cobertura, FALSE si no.
   */
  public function hasCategoryCoverage($postalCode, $categoryName) {
    if (!$postalCode || !$categoryName) {
      return FALSE;
    }

    // Convertimos la categoría a buscar en minúsculas conforme al slug en base de datos.
    $normalizedCategory = strtolower(trim($categoryName));

    $query = $this->database->select('michelob_corona_bot_postal_code', 'pc');
    $query->join('michelob_corona_bot_postal_code_coverage', 'pcc', 'pc.id = pcc.postal_code_id');
    $query->join('michelob_corona_bot_coverage', 'c', 'pcc.coverage_id = c.id');
    $query->condition('pc.postal_code', $postalCode);
    $query->condition('c.name', $normalizedCategory);

    $result = $query->countQuery()->execute()->fetchField();

    return $result > 0;
  }

  /**
   * Verifica si el código postal tiene cobertura 'TADA'.
   */
  private function hasTadaCoverage($postalCode) {
    return $this->hasCategoryCoverage($postalCode, 'tada');
  }

  /**
   * Busca premios DEFAULT disponibles para una ubicación.
   */
  private function findAvailableDefaultPrizes($city, $postalCode) {
    $query = $this->database->select(self::TABLE, 'p');
    $query->fields('p');
    $query->condition('p.prize_type', 'DEFAULT');
    $query->condition('p.active', 1);
    $query->condition('p.stock_available', 0, '>');

    $this->applyLocationCondition($query, $postalCode);

    return $query->execute()->fetchAll();
  }

  /**
   * Busca un premio de inventario específico (mega, boletos partidos, club tada, premio_leyenda).
   */
  private function findSpecificInventoryPrize(array $allowedIds, $city, $postalCode) {
    $query = $this->database->select(self::TABLE, 'p');
    $query->fields('p');
    $query->condition('p.id', $allowedIds, 'IN');
    // Buscamos explícitamente esos tipos de premio.
    $types = ['mega', 'boletos_partidos', 'club_tada', 'premio_leyenda'];
    $orCondition = $query->orConditionGroup();
    foreach ($types as $type) {
      // Usar LIKE para una coincidencia de case-insensitive aproximada.
      $orCondition->condition('p.prize_type', '%' . $this->database->escapeLike($type) . '%', 'LIKE');
    }
    $query->condition($orCondition);

    $query->condition('p.active', 1);
    $query->condition('p.stock_available', 0, '>');

    $this->applyLocationCondition($query, $postalCode);

    // Priorizar 'boletos_partidos' sobre otros tipos.
    $query->addExpression("CASE WHEN p.prize_type = 'boletos_partidos' THEN 1 ELSE 0 END", 'is_priority');
    $query->orderBy('is_priority', 'DESC');

    $query->orderRandom();

    return $query->range(0, 1)->execute()->fetch();
  }

  /**
   * Verifica si existe ALGÚN premio activo para la ubicación dada.
   */
  private function hasCoverage($city, $postalCode) {
    // Buscar premios activos con stock > 0.
    $query = $this->database->select(self::TABLE, 'p');
    $query->fields('p', ['id']);
    $query->condition('p.active', 1);
    $query->condition('p.stock_available', 0, '>');

    // Check de ubicación (All OR Specific matching).
    $this->applyLocationCondition($query, $postalCode);

    $result = $query->range(0, 1)->execute()->fetchField();
    return (bool) $result;
  }

  /**
   * Busca un premio de un tipo específico para la ubicación.
   */
  private function findAvailablePrize($type, $city, $postalCode) {
    $query = $this->database->select(self::TABLE, 'p');
    $query->fields('p');
    $query->condition('p.prize_type', $type);
    $query->condition('p.active', 1);
    $query->condition('p.stock_available', 0, '>');

    $this->applyLocationCondition($query, $postalCode);

    // Ordenar random o por prioridad si fuera necesario.
    $query->orderRandom();

    return $query->range(0, 1)->execute()->fetch();
  }

  /**
   * Helper aplica condición de ubicación (All OR (Specific AND Matching PC)).
   */
  private function applyLocationCondition($query, $postalCode) {
    // Lógica: (mode = 'all') OR (mode = 'specific' AND exists in pivot with this postcode).

    // Obtener IDs de códigos postales que coinciden con el string $postalCode.
    $pcId = $this->database->select('michelob_corona_bot_postal_code', 'pc')
      ->fields('pc', ['id'])
      ->condition('postal_code', $postalCode)
      ->execute()
      ->fetchField();

    if (!$pcId) {
      // Si el CP no existe en nuestra DB, solo premios 'all' pueden aplicar.
      $query->condition('p.postal_code_mode', 'all');
      return;
    }

    $orGroup = $query->orConditionGroup()
      ->condition('p.postal_code_mode', 'all')
      ->condition('p.id', $this->getPrizesForPostalCodeIdSubquery($pcId), 'IN');

    $query->condition($orGroup);
  }

  /**
   * Helper subquery para IDs de premios vinculados a un CP ID.
   */
  private function getPrizesForPostalCodeIdSubquery($pcId) {
    return $this->database->select('michelob_corona_bot_prize_postal_code', 'pivot')
      ->fields('pivot', ['prize_id'])
      ->condition('postal_code_id', $pcId);
  }

  /**
   * Evalúa y determina el premio para un usuario basado en reglas de negocio.
   */
  public function evaluateTypePrizeForUser($variables){
    $user_id = $variables['users_field_data']['user_id'];
    if (empty($user_id)) {
      return 1;
    }
    $prizeEvaluation = $variables['prize_winner'] ?? NULL;
    if (!$prizeEvaluation) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('evaluateTypePrizeForUser: No se encontró evaluación de premio para usuario ID @id.', ['@id' => $user_id]);
      return 1;
    }
    switch ($prizeEvaluation['type']) {
      case 'default':
        return 2;

      case 'mega':
        return 3;

      case 'boletos_partidos':
        return 4;

      case 'club_tada':
        return 5;

      case 'premio_leyenda':
        return 7;

      case 'consolacion':
        return 6;

      default:
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('evaluateTypePrizeForUser: Tipo de premio desconocido para usuario ID @id.', ['@id' => $user_id]);
        return 1;
    }

  }

  /**
   * Guarda el registro de un premio ganado por un usuario.
   *
   * @param int $userId
   *   ID del usuario.
   * @param int $prizeId
   *   ID del premio.
   * @param int $codeRegistryId
   *   ID del registro del código usado.
   */
  public function saveWinner($userId, $prizeId, $codeRegistryId) {
    try {
      $prizeName = '';
      $prizeType = '';
      $prizeCategory = '';
      $prize = $this->getPrizeById($prizeId);
      if ($prize) {
        $prizeName = $prize->name;
        $prizeType = $prize->prize_type ?? '';
        $prizeCategory = $prize->prize_category ?? '';
      }

      $expiresAt = NULL;
      // Solo calculamos expiración si es un premio por default (Oxxo, Tada, Modelorama).
      if ($prizeType === 'default' && !empty($prizeCategory)) {
        $config = \Drupal::configFactory()->get('michelob_corona_bot_config_general.settings');
        $hours = 0;

        switch (strtolower($prizeCategory)) {
          case 'oxxo':
            $hours = $config->get('redencion_multicanal_oxxo_expiration_hours') ?: 24;
            break;

          case 'tada':
            $hours = $config->get('redencion_multicanal_tada_expiration_hours') ?: 24;
            break;

          case 'modelorama':
            $hours = $config->get('redencion_multicanal_modelorama_expiration_hours') ?: 24;
            break;
        }

        if ($hours > 0) {
          // Calculamos la fecha y hora sumando las horas a la hora actual.
          $expiresAt = date('Y-m-d H:i:s', strtotime("+$hours hours"));
        }
      }

      $insert_fields = [
        'user_id' => $userId,
        'prize_id' => $prizeId,
        'prize_name' => $prizeName,
        'prize_type' => $prizeType,
        'code_registry_id' => $codeRegistryId,
      ];

      // Si calculamos una fecha de expiración, la agregamos a los campos a insertar.
      if ($expiresAt !== NULL) {
        $insert_fields['expires_at'] = $expiresAt;
        // Se asigna automáticamente al ganar.
        $insert_fields['status'] = 0;
      }

      $this->database->insert('michelob_corona_bot_winner')
        ->fields($insert_fields)
        ->execute();

      // Actualizar contador de premios del usuario.
      $today = date('Y-m-d');
      $this->database->update('michelob_corona_bot_limits_user')
        ->condition('user_id', $userId)
        ->condition('limit_date', $today)
        ->expression('limit_wins', 'limit_wins + 1')
        ->execute();
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->error('Error guardando ganador: @error', [
        '@error' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Registra la selección del premio por defecto elegida por el usuario.
   *
   * @param int $userId
   *   ID del usuario.
   * @param string $prizeName
   *   Nombre del premio seleccionado (coincide con el nombre en DB).
   *
   * @return int
   *   1 Error / Premio no disponible o stock agotado, Usuario sin participación previa.
   *   2 Éxito / Premio asignado correctamente, stock descontado.
   */
  public function setUserDefaultPrize($userId, $prizeName) {
    try {
      // 1. Obtener última participación (código registry).
      $lastRegistry = $this->database->select('michelob_corona_bot_code_registry', 'r')
        ->fields('r', ['id'])
        ->condition('user_id', $userId)
        ->orderBy('created_at', 'DESC')
        ->range(0, 1)
        ->execute()
        ->fetch();

      if (!$lastRegistry) {
        return 1;
      }

      // 2. Buscar el premio por DEFAULT por nombre.
      $prize = $this->database->select(self::TABLE, 'p')
        ->fields('p', ['id'])
        ->condition('name', $prizeName)
        ->condition('prize_type', 'default')
        ->condition('active', 1)
        ->execute()
        ->fetch();

      if (!$prize) {
        \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')->warning('setUserDefaultPrize: Premio por defecto no encontrado o inactivo para el nombre @name.', ['@name' => $prizeName]);
        return 1;
      }

      // 3. Reducir el stock del premio y guardarlo como ganador.
      if ($this->decreaseStock($prize->id)) {
        $this->saveWinner($userId, $prize->id, $lastRegistry->id);
        return 2;
      }

      return 1;
    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot')->error('Error en setUserDefaultPrize: @e', ['@e' => $e->getMessage()]);
      return 1;
    }
  }

  /**
   * Expira premios cuyo tiempo límite se ha cumplido.
   *
   * Busca premios en estado 0 (Asignado/Pendiente) cuya fecha de
   * expiración (expires_at) sea menor a la fecha actual y los pasa a estado 2 (Vencido).
   *
   * @param int|null $userId
   *   (Opcional) ID del usuario. Si se proporciona, solo expira los premios
   *   de ese usuario específico (útil para validaciones Just-in-Time).
   *   Si no se proporciona, evalúa toda la tabla (útil para cron general).
   *
   * @return int
   *   El número de premios que fueron expirados.
   */
  public function expirePendingPrizes($userId = NULL) {
    $now = date('Y-m-d H:i:s');
    $num_updated = 0;

    try {
      $query = $this->database->update('michelob_corona_bot_winner')
        // 2 = Vencido
        ->fields(['status' => 2])
        ->condition('status', 0)
        ->condition('expires_at', $now, '<')
        ->isNotNull('expires_at');

      if ($userId) {
        $query->condition('user_id', $userId);
      }

      $num_updated = $query->execute();

      if ($num_updated > 0) {
        \Drupal::logger('michelob_corona_bot_cron')->info('Se actualizaron @count premios a estado Vencido (Status 2). UserId: @uid', [
          '@count' => $num_updated,
          '@uid' => $userId ?? 'Todos',
        ]);
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('michelob_corona_bot_cron')->error('Error expirando premios: @message', [
        '@message' => $e->getMessage(),
      ]);
    }

    return $num_updated;
  }

}
