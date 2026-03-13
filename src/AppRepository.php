<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot;

use Drupal\co_150_core\Service\SendCDP;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\node\Entity\Node;
use Drupal\Core\Url;
use Drupal\taxonomy\Entity\Term;
use Drupal\file\Entity\File;

/**
 * {@inheritdoc}
 */
class AppRepository {

  /**
   * {@inheritdoc}
   */
  protected $connection;

  /**
   * {@inheritdoc}
   */
  public function __construct()
  {
    $this->connection = \Drupal::database();
  }

  /**
   * {@inheritdoc}
   */
  public function getConnection()
  {
    return $this->connection;
  }

  /**
   * Obtiene las tiendas más cercanas a una coordenada dada.
   */
  public function getStoresNear($lat, $lng, $radius_km = 5, $channel = NULL) {
    if (empty($lat) || empty($lng)) {
      return [];
    }

    $query = $this->connection->select('michelob_corona_bot_stores', 's');
    $query->fields('s', ['store_id', 'name', 'channel', 'lat', 'lng']);

    // Calcular distancia en KM (Fórmula de Haversine). 6371 es el radio de la Tierra en km.
    $formula = '(6371 * acos(cos(radians(:lat)) * cos(radians(s.lat)) * cos(radians(s.lng) - radians(:lng)) + sin(radians(:lat)) * sin(radians(s.lat))))';
    $query->addExpression($formula, 'distance_km', [':lat' => $lat, ':lng' => $lng]);

    // Filtrar por radio.
    $query->havingCondition('distance_km', $radius_km, '<=');

    // Opcionalmente filtrar por canal (ej. modelorama, oxxo).
    if (!empty($channel)) {
      $query->condition('s.channel', strtolower($channel));
    }

    $query->orderBy('distance_km', 'ASC');

    $result = $query->execute()->fetchAll(\PDO::FETCH_ASSOC);

    // Formatear distancias y tipos.
    foreach ($result as &$row) {
      if (isset($row['distance_km'])) {
        $row['distance_km'] = round((float) $row['distance_km'], 2);
      }
      $row['lat'] = (float) $row['lat'];
      $row['lng'] = (float) $row['lng'];
    }

    return $result;
  }

}
