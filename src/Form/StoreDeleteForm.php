<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Formulario de confirmación para eliminar una tienda.
 */
class StoreDeleteForm extends ConfirmFormBase {

  /**
   * El ID de la tienda a eliminar.
   *
   * @var string
   */
  protected $storeId;

  /**
   * El objeto de la tienda.
   *
   * @var object
   */
  protected $store;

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
    return 'whatsapp_controller_functions_michelob_corona_bot_store_delete_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->t('¿Estás seguro de que quieres eliminar la tienda "%name" (%id)?', [
      '%name' => $this->store->name ?? 'Desconocido',
      '%id' => $this->storeId,
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return new Url('whatsapp_controller_functions_michelob_corona_bot.store_list');
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return $this->t('Esta acción no se puede deshacer. Se eliminará permanentemente la tienda.');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $store_id = NULL) {
    $this->storeId = $store_id;
    $this->store = $this->storeService->getStore($store_id);

    if (!$this->store) {
      throw new NotFoundHttpException();
    }

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    try {
      $this->storeService->deleteStore($this->storeId);
      $this->messenger()->addStatus($this->t('La tienda "%name" ha sido eliminada.', [
        '%name' => $this->store->name,
      ]));
    }
    catch (\Exception $e) {
      $this->messenger()->addError($this->t('Error al eliminar la tienda: @error', [
        '@error' => $e->getMessage(),
      ]));
    }

    $form_state->setRedirect('whatsapp_controller_functions_michelob_corona_bot.store_list');
  }

}
