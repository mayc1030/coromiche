<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Formulario para crear/editar tiendas.
 */
class StoreManagementForm extends FormBase {

  /**
   * StoreService.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\StoreService
   */
  protected $storeService;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    $instance = parent::create($container);
    $instance->storeService = $container->get('whatsapp_controller_functions_michelob_corona_bot.store');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'whatsapp_controller_functions_michelob_corona_bot_store_management_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $store_id = NULL) {
    $store = NULL;
    $is_edit = FALSE;

    if ($store_id) {
      $store = $this->storeService->getStore($store_id);
      if (!$store) {
        throw new NotFoundHttpException();
      }
      $is_edit = TRUE;
    }

    $form['#tree'] = TRUE;

    $form['store_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('ID de Tienda'),
      '#description' => $this->t('Identificador único (ej: MOD001, OXX042).'),
      '#default_value' => $store->store_id ?? '',
      '#required' => TRUE,
      '#maxlength' => 64,
      '#disabled' => $is_edit,
    ];

    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nombre'),
      '#default_value' => $store->name ?? '',
      '#required' => TRUE,
      '#maxlength' => 255,
    ];

    $form['channel'] = [
      '#type' => 'select',
      '#title' => $this->t('Canal'),
      '#options' => [
        'modelorama' => 'Modelorama',
        'oxxo' => 'Oxxo',
      ],
      '#default_value' => $store->channel ?? 'modelorama',
      '#required' => TRUE,
    ];

    $form['address'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Dirección'),
      '#default_value' => $store->address ?? '',
      '#rows' => 2,
    ];

    $form['lat'] = [
      '#type' => 'number',
      '#title' => $this->t('Latitud'),
      '#default_value' => $store->lat ?? 0,
      '#step' => 0.000001,
      '#min' => -90,
      '#max' => 90,
    ];

    $form['lng'] = [
      '#type' => 'number',
      '#title' => $this->t('Longitud'),
      '#default_value' => $store->lng ?? 0,
      '#step' => 0.000001,
      '#min' => -180,
      '#max' => 180,
    ];

    // Store original ID for edit mode.
    $form['original_store_id'] = [
      '#type' => 'hidden',
      '#value' => $store->store_id ?? '',
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $is_edit ? $this->t('Actualizar Tienda') : $this->t('Crear Tienda'),
      '#button_type' => 'primary',
    ];

    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancelar'),
      '#url' => Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.store_list'),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $store_id = trim($form_state->getValue('store_id'));
    $original_id = $form_state->getValue('original_store_id');

    if (empty($store_id)) {
      $form_state->setErrorByName('store_id', $this->t('El ID de tienda es requerido.'));
      return;
    }

    // En modo crear, verificar que el ID no exista.
    if (empty($original_id)) {
      $existing = $this->storeService->getStore($store_id);
      if ($existing) {
        $form_state->setErrorByName('store_id', $this->t('Ya existe una tienda con el ID "@id".', ['@id' => $store_id]));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $data = [
      'store_id' => trim($form_state->getValue('store_id')),
      'name' => trim($form_state->getValue('name')),
      'channel' => $form_state->getValue('channel'),
      'address' => trim($form_state->getValue('address')),
      'lat' => floatval($form_state->getValue('lat')),
      'lng' => floatval($form_state->getValue('lng')),
    ];

    $original_id = $form_state->getValue('original_store_id');
    $is_edit = !empty($original_id);

    try {
      $this->storeService->upsertStore($data);

      if ($is_edit) {
        $this->messenger()->addStatus($this->t('Tienda "@name" actualizada correctamente.', ['@name' => $data['name']]));
      }
      else {
        $this->messenger()->addStatus($this->t('Tienda "@name" creada correctamente.', ['@name' => $data['name']]));
      }
    }
    catch (\Exception $e) {
      $this->messenger()->addError($this->t('Error: @error', ['@error' => $e->getMessage()]));
    }

    $form_state->setRedirect('whatsapp_controller_functions_michelob_corona_bot.store_list');
  }

}
