<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulario de confirmación para eliminar TODAS las tiendas.
 */
class StoreDeleteAllForm extends ConfirmFormBase {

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
    return 'whatsapp_controller_functions_michelob_corona_bot_store_delete_all_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    $count = $this->storeService->countStores();
    return $this->t('¿Estás seguro de que quieres eliminar TODAS las tiendas (@count)?', [
      '@count' => $count,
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
    return $this->t('Esta acción no se puede deshacer. Se eliminarán permanentemente TODAS las tiendas registradas.');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    try {
      $deleted = $this->storeService->deleteAllStores();
      $this->messenger()->addWarning($this->t('Se eliminaron @count tiendas.', ['@count' => $deleted]));
    }
    catch (\Exception $e) {
      $this->messenger()->addError($this->t('Error: @error', ['@error' => $e->getMessage()]));
    }

    $form_state->setRedirect('whatsapp_controller_functions_michelob_corona_bot.store_list');
  }

}
