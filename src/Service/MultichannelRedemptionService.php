<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Service;

use Drupal\Core\Database\Connection;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Service for Multichannel Redemption (Redención Multicanal).
 */
class MultichannelRedemptionService {

  /**
   * Database connection service.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  /**
   * Config factory service.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * Constructor.
   *
   * @param \Drupal\Core\Database\Connection $database
   *   Database connection.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   Config factory service.
   */
  public function __construct(Connection $database, ConfigFactoryInterface $configFactory) {
    $this->database = $database;
    $this->configFactory = $configFactory;
  }

  /**
   * Obtiene los SKUs OXXO desde la configuración general según la región.
   *
   * Retornos:
   * - Array vacío: Si no hay SKUs configurados para la región aplicable.
   * - Array con SKUs: Los valores ingresados en la configuración.
   *
   * @param int|null $userId
   *   El id del usuario (opcional). Si se provee, busca su CP en BD.
   *
   * @return array
   *   Arreglo con los SKUs de OXXO aplicables.
   */
  public function getOxxoSkus($userId = NULL) {
    $config = $this->configFactory->get('michelob_corona_bot_config_general.settings');

    // 1. Siempre obtenemos los SKUs Generales (Nacionales).
    $skus = $config->get('redencion_multicanal_oxxo_skus_general') ?: [];

    // 2. Si tenemos el ID del Usuario, sacamos sus datos de ubicación.
    if (!empty($userId)) {
      $user = $this->database->select('whatsapp_controller_functions_michelob_corona_bot_user', 'u')
        ->fields('u', ['city', 'postal_code'])
        ->condition('id', $userId)
        ->execute()
        ->fetch();

      if ($user && !empty($user->postal_code)) {
        // En este caso detectamos por Código Postal, pero también tienes la "city" disponible en $user->city si la ocuparas.
        $region = $this->getRegionByPostalCode($user->postal_code);

        if ($region) {
          // Normalizar: minúsculas, sin acentos, espacios → guiones bajos.
          $region_normalized = mb_strtolower($region);
          $region_normalized = str_replace(' ', '_', $region_normalized);
          // Remover acentos comunes.
          $region_normalized = strtr($region_normalized, [
            'á' => 'a',
            'é' => 'e',
            'í' => 'i',
            'ó' => 'o',
            'ú' => 'u',
            'ñ' => 'n',
            'ü' => 'u',
          ]);
          $config_key = 'redencion_multicanal_oxxo_skus_' . $region_normalized;
          $skus_region = $config->get($config_key) ?: [];

          // Sumamos los SKUs de la región a los generales.
          $skus = array_merge($skus, $skus_region);
        }
      }
    }

    // Retornamos el array único de SKUs (por si hay repetidos).
    return array_unique($skus);
  }

  /**
   * Determina la región comercial basada en el código postal del usuario.
   *
   * Consulta la relación CP → Región desde la base de datos
   * (configurada en el admin: Ciudades, CP, Coberturas → tab Regiones).
   *
   * @param string $postalCode
   *   El código postal del usuario.
   *
   * @return string|null
   *   El nombre de la región o NULL si no hay coincidencia.
   */
  private function getRegionByPostalCode($postalCode) {
    $postalCode = trim($postalCode);

    if (empty($postalCode)) {
      return NULL;
    }

    // Buscar el ID del código postal en la tabla de CPs.
    $postal_id = $this->database->select('michelob_corona_bot_postal_code', 'pc')
      ->fields('pc', ['id'])
      ->condition('postal_code', $postalCode)
      ->execute()
      ->fetchField();

    if (!$postal_id) {
      return NULL;
    }

    // Buscar la región asignada a este CP.
    $query = $this->database->select('michelob_corona_bot_postal_code_region', 'pcr');
    $query->join('michelob_corona_bot_region', 'r', 'pcr.region_id = r.id');
    $query->fields('r', ['name']);
    $query->condition('pcr.postal_code_id', $postal_id);
    $region_name = $query->execute()->fetchField();

    return $region_name ?: NULL;
  }

}
