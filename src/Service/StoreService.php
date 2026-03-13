<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

use Drupal\Core\Database\Connection;

/**
 * Service for store management.
 */
class StoreService {

  /**
   * Database connection.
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
  public function __construct(Connection $database) {
    $this->database = $database;
  }

  /**
   * Get all stores.
   *
   * @return array
   *   Array of store objects.
   */
  public function getAllStores() {
    return $this->database->select('michelob_corona_bot_stores', 's')
      ->fields('s')
      ->orderBy('name', 'ASC')
      ->execute()
      ->fetchAll();
  }

  /**
   * Get stores filtered by channel.
   *
   * @param string $channel
   *   The channel to filter by (e.g., 'modelorama', 'oxxo').
   *
   * @return array
   *   Array of store objects.
   */
  public function getStoresByChannel($channel) {
    return $this->database->select('michelob_corona_bot_stores', 's')
      ->fields('s')
      ->condition('channel', $channel)
      ->orderBy('name', 'ASC')
      ->execute()
      ->fetchAll();
  }

  /**
   * Get a single store by ID.
   *
   * @param string $store_id
   *   The store ID.
   *
   * @return object|null
   *   The store object or NULL.
   */
  public function getStore($store_id) {
    return $this->database->select('michelob_corona_bot_stores', 's')
      ->fields('s')
      ->condition('store_id', $store_id)
      ->execute()
      ->fetch();
  }

  /**
   * Delete a store by ID.
   *
   * @param string $store_id
   *   The store ID to delete.
   *
   * @return int
   *   Number of rows deleted.
   */
  public function deleteStore($store_id) {
    return $this->database->delete('michelob_corona_bot_stores')
      ->condition('store_id', $store_id)
      ->execute();
  }

  /**
   * Delete all stores.
   *
   * @return int
   *   Number of rows deleted.
   */
  public function deleteAllStores() {
    return $this->database->delete('michelob_corona_bot_stores')
      ->execute();
  }

  /**
   * Count stores, optionally by channel.
   *
   * @param string|null $channel
   *   Optional channel filter.
   *
   * @return int
   *   Number of stores.
   */
  public function countStores($channel = NULL) {
    $query = $this->database->select('michelob_corona_bot_stores', 's');
    if ($channel) {
      $query->condition('channel', $channel);
    }
    return (int) $query->countQuery()->execute()->fetchField();
  }

  /**
   * Upsert a store (insert or update on duplicate store_id).
   *
   * @param array $data
   *   Store data with keys: store_id, name, channel, address, lat, lng.
   */
  public function upsertStore(array $data) {
    $this->database->merge('michelob_corona_bot_stores')
      ->key('store_id', $data['store_id'])
      ->fields([
        'name' => $data['name'],
        'channel' => $data['channel'],
        'address' => $data['address'] ?? '',
        'lat' => $data['lat'] ?? 0,
        'lng' => $data['lng'] ?? 0,
      ])
      ->execute();
  }

}
