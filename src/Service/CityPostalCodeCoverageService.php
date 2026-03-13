<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

/**
 * Servicio para gestionar ciudades, códigos postales y coberturas.
 */
class CityPostalCodeCoverageService {

  const TABLE_CITY = 'michelob_corona_bot_city';
  const TABLE_POSTAL = 'michelob_corona_bot_postal_code';

  /**
   * Valida si existe un código postal.
   *
   * Retornos:
   * - 1: Error
   * - 2: Existe
   * - 3: No existe.
   */
  public static function existeCodigoPostal($postal_code)
  {
    try {
      if (empty($postal_code)) {
        return 1;
      }

      $id = \Drupal::database()->select(self::TABLE_POSTAL, 'p')
        ->fields('p', ['id'])
        ->condition('postal_code', trim($postal_code))
        ->execute()
        ->fetchField();

      return $id ? 2 : 3;
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('existeCodigoPostal: @error', ['@error' => $e->getMessage()]);
      return 1;
    }
  }

  /**
   * Obtiene ciudad por código postal.
   */
  public static function obtenerPorCodigoPostal($postal_code)
  {
    try {
      if (empty($postal_code)) {
        return NULL;
      }

      $query = \Drupal::database()->select(self::TABLE_POSTAL, 'p');
      $query->join(self::TABLE_CITY, 'c', 'c.id = p.city_id');

      $query->fields('p', ['id', 'postal_code']);
      $query->addField('c', 'name', 'city_name');

      $query->condition('p.postal_code', trim($postal_code));

      $result = $query->execute()->fetchObject();

      if (!$result) {
        return NULL;
      }

      return [
        'postal_code' => $result->postal_code,
        'city' => $result->city_name,
      ];
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('obtenerPorCodigoPostal: @error', ['@error' => $e->getMessage()]);
      return NULL;
    }
  }

  /**
   * Obtiene códigos postales por nombre de ciudad.
   *
   * @param string $city_name
   *   Nombre de la ciudad.
   *
   * @return array|null
   *   Lista de códigos postales con sus datos o NULL si no hay resultados.
   */
  public static function obtenerPorCiudad($city_name)
  {
    try {
      if (empty($city_name)) {
        return NULL;
      }

      $query = \Drupal::database()->select(self::TABLE_POSTAL, 'p');
      $query->join(self::TABLE_CITY, 'c', 'c.id = p.city_id');

      $query->fields('p', ['id', 'postal_code']);
      $query->addField('c', 'name', 'city_name');

      $query->condition('c.name', trim($city_name));

      $result = $query->execute()->fetchAll();

      if (!$result) {
        return NULL;
      }

      $data = [];
      foreach ($result as $row) {
        if (!isset($data[$row->postal_code])) {
          $data[$row->postal_code] = [
            'postal_code' => $row->postal_code,
            'city' => $row->city_name,
          ];
        }
      }

      return array_values($data);
    }
    catch (\Exception $e) {
      \Drupal::logger('whatsapp_controller_functions_michelob_corona_bot')
        ->error('obtenerPorCiudad: @error', ['@error' => $e->getMessage()]);
      return NULL;
    }
  }

}
