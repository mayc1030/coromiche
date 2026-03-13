<?php

namespace Drupal\whatsapp_controller_functions_michelob_corona_bot\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formulario para crear/editar premios con franjas horarias.
 */
class PrizeManagementForm extends FormBase {

  /**
   * PrizeService.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\PrizeService
   */
  protected $prizeService;

  /**
   * PrizeSlotService.
   *
   * @var \Drupal\whatsapp_controller_functions_michelob_corona_bot\Service\PrizeSlotService
   */
  protected $prizeSlotService;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container)
  {
    $instance = parent::create($container);
    $instance->prizeService = $container->get('whatsapp_controller_functions_michelob_corona_bot.prize');
    $instance->prizeSlotService = $container->get('whatsapp_controller_functions_michelob_corona_bot.prize_slot');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId()
  {
    return 'whatsapp_controller_functions_michelob_corona_bot_prize_management_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $prize_id = NULL)
  {
    $prize = NULL;
    $slots = [];

    // Si estamos editando, cargar el premio y sus franjas.
    if ($prize_id) {
      $prize = $this->prizeService->getPrizeById($prize_id);
      if ($prize) {
        $slots = $this->prizeSlotService->getSlotsByPrize($prize_id);
      }
    }

    $form['#tree'] = TRUE;
    $form['#attached']['library'][] = 'core/drupal.dialog.ajax';
    $form['#prefix'] = '<div id="config-form-wrapper">';
    $form['#suffix'] = '</div>';

    // Información del premio.
    $form['prize'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Información del Premio'),
    ];

    $form['prize']['prize_id'] = [
      '#type' => 'hidden',
      '#value' => $prize ? $prize->id : NULL,
    ];

    $form['prize']['prize_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Tipo de Premio'),
      '#required' => TRUE,
      '#options' => [
        '' => $this->t('-- Seleccionar --'),
        'default' => 'DEFAULT',
        'mega' => 'MEGA',
        'boletos_partidos' => 'BOLETOS PARTIDOS',
        'club_tada' => 'CLUB TADA',
        'consolacion' => 'CONSOLACION',
        'premio_leyenda' => 'PREMIO LEYENDA',
      ],
      '#default_value' => $prize ? ($prize->prize_type ?? '') : '',
      '#ajax' => [
        'callback' => '::updateFormFieldsCallback',
        'wrapper' => 'config-form-wrapper',
        'event' => 'change',
      ],
    ];

    $prize_type_selected = $form_state->getValue(['prize', 'prize_type']) ?? ($prize ? ($prize->prize_type ?? '') : '');

    $category_options = ['' => $this->t('-- Seleccionar --')];
    if ($prize_type_selected === 'default') {
      $category_options += [
        'TADA' => 'TADA',
        'MODELORAMA' => 'MODELORAMA',
        'OXXO' => 'OXXO',
      ];
    }
    elseif ($prize_type_selected === 'boletos_partidos') {
      $category_options += [
        'SENCILLO' => 'SENCILLO',
        'DOBLE' => 'DOBLE',
      ];
    }

    $form['prize']['prize_category'] = [
      '#type' => 'select',
      '#title' => $this->t('Categoría (Obligatorio para DEFAULT y BOLETOS PARTIDOS)'),
      '#options' => $category_options,
      '#default_value' => $prize ? ($prize->prize_category ?? '') : '',
      '#states' => [
        'visible' => [
          ':input[name="prize[prize_type]"]' => [
            ['value' => 'default'],
            ['value' => 'boletos_partidos'],
          ],
        ],
        'required' => [
          ':input[name="prize[prize_type]"]' => [
            ['value' => 'default'],
            ['value' => 'boletos_partidos'],
          ],
        ],
      ],
    ];

    $form['prize']['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nombre del Premio'),
      '#required' => TRUE,
      '#default_value' => $prize ? $prize->name : '',
      '#maxlength' => 255,
    ];

    $form['prize']['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Descripción'),
      '#default_value' => $prize ? $prize->description : '',
      '#rows' => 3,
    ];

    $form['prize']['bot_display_text'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Texto para mostrar en bot'),
      '#required' => TRUE,
      '#default_value' => $prize ? ($prize->bot_display_text ?? '') : '',
      '#rows' => 3,
      '#description' => $this->t('Texto que se mostrará al usuario en el bot de WhatsApp.'),
    ];

    $form['prize']['stock'] = [
      '#type' => 'number',
      '#title' => $this->t('Stock Total'),
      '#required' => TRUE,
      '#default_value' => $prize ? $prize->stock : 0,
      '#min' => 0,
      '#description' => $this->t('Cantidad total de premios disponibles.'),
    ];

    $form['prize']['max_wins_per_user'] = [
      '#type' => 'number',
      '#title' => $this->t('Máx. Ganadas por Usuario'),
      '#required' => TRUE,
      '#default_value' => $prize ? ($prize->max_wins_per_user ?? 1) : 1,
      '#min' => 1,
      '#description' => $this->t('Máximo de veces que un usuario puede ganar este premio.'),
    ];

    $form['prize']['active'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Activo'),
      '#default_value' => $prize ? $prize->active : 1,
    ];

    // Sección de Códigos Postales.
    $form['postal_codes'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Códigos Postales'),
    ];

    $form['postal_codes']['postal_code_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Aplicar a'),
      '#options' => [
        'all' => $this->t('🌎 Todos los códigos postales'),
        'specific' => $this->t('📍 Códigos postales específicos'),
      ],
      '#default_value' => $prize ? ($prize->postal_code_mode ?? 'all') : 'all',
    ];

    // Obtener CPs agrupados por ciudad.
    $postalCodesGrouped = $this->prizeService->getAllPostalCodesGroupedByCity();
    $selectedPostalCodes = [];
    if ($prize) {
      $selectedPostalCodes = $this->prizeService->getPostalCodesByPrize($prize->id);
    }

    $form['postal_codes']['postal_code_ids'] = [
      '#type' => 'container',
      '#states' => [
        'visible' => [
          ':input[name="postal_codes[postal_code_mode]"]' => ['value' => 'specific'],
        ],
      ],
    ];

    if (!empty($postalCodesGrouped)) {
      foreach ($postalCodesGrouped as $cityName => $postalCodes) {
        $form['postal_codes']['postal_code_ids'][$cityName] = [
          '#type' => 'details',
          '#title' => $cityName . ' (' . count($postalCodes) . ')',
          '#open' => FALSE,
        ];
        $form['postal_codes']['postal_code_ids'][$cityName]['codes'] = [
          '#type' => 'checkboxes',
          '#options' => $postalCodes,
          '#default_value' => $selectedPostalCodes,
        ];
      }
    }
    else {
      $form['postal_codes']['postal_code_ids']['empty'] = [
        '#markup' => '<em>' . $this->t('No hay códigos postales cargados en el sistema.') . '</em>',
      ];
    }

    // Mensaje informativo para premios de consolación.
    $form['consolacion_notice'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['messages', 'messages--info'],
        'style' => 'margin-bottom: 20px;',
      ],
      '#states' => [
        'visible' => [
          ':input[name="prize[prize_type]"]' => [
            ['value' => 'consolacion'],
            ['value' => 'default'],
          ],
        ],
      ],
    ];
    $form['consolacion_notice']['text'] = [
      '#markup' => '<strong>' . $this->t('Los premios de DEFAULT y CONSOLACIÓN están disponibles todo el día, todos los días.') . '</strong><br>' .
      $this->t('No es necesario configurar franjas horarias. Se creará automáticamente una franja diaria de 00:00 a 23:59.'),
    ];

    // Franjas horarias.
    $form['slots'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Franjas Horarias'),
      '#prefix' => '<div id="slots-wrapper">',
      '#suffix' => '</div>',
      '#states' => [
        'invisible' => [
          ':input[name="prize[prize_type]"]' => [
            ['value' => 'consolacion'],
            ['value' => 'default'],
          ],
        ],
      ],
    ];

    $form['slots']['description'] = [
      '#markup' => '<p><em>' . $this->t('Configure cuándo estará disponible este premio. Puede agregar múltiples franjas horarias.') . '</em></p>',
    ];

    // Número de franjas (por defecto 1 para nuevo premio, o las existentes).
    $num_slots = $form_state->get('num_slots');
    if ($num_slots === NULL) {
      $num_slots = !empty($slots) ? count($slots) : 1;
      $form_state->set('num_slots', $num_slots);
    }

    // Renderizar cada franja.
    for ($i = 0; $i < $num_slots; $i++) {
      $slot = $slots[$i] ?? NULL;

      $form['slots']['slot'][$i] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Franja #@num', ['@num' => $i + 1]),
        '#collapsible' => TRUE,
        '#collapsed' => FALSE,
      ];

      $form['slots']['slot'][$i]['slot_id'] = [
        '#type' => 'hidden',
        '#value' => $slot ? $slot->id : NULL,
      ];

      $form['slots']['slot'][$i]['recurrence_type'] = [
        '#type' => 'select',
        '#title' => $this->t('Tipo de Recurrencia'),
        '#options' => [
          'specific_date' => $this->t('Fecha Específica'),
          'daily' => $this->t('Diaria (todos los días)'),
          'weekly' => $this->t('Semanal (cada semana)'),
        ],
        '#default_value' => $slot ? $slot->recurrence_type : 'specific_date',

        '#ajax' => [
          'callback' => '::updateSlotFieldsCallback',
          'wrapper' => 'slot-' . $i . '-fields',
          'event' => 'change',
        ],
      ];

      $recurrence_type = $form_state->getValue(['slots', 'slot', $i, 'recurrence_type']);
      if ($recurrence_type === NULL) {
        $recurrence_type = $slot ? $slot->recurrence_type : 'specific_date';
      }

      $form['slots']['slot'][$i]['fields'] = [
        '#type' => 'container',
        '#prefix' => '<div id="slot-' . $i . '-fields">',
        '#suffix' => '</div>',
      ];

      // Campo para día de la semana (solo si es weekly).
      if ($recurrence_type === 'weekly') {
        $form['slots']['slot'][$i]['fields']['day_of_week'] = [
          '#type' => 'select',
          '#title' => $this->t('Día de la Semana'),
          '#options' => [
            'lunes' => $this->t('Lunes'),
            'martes' => $this->t('Martes'),
            'miércoles' => $this->t('Miércoles'),
            'jueves' => $this->t('Jueves'),
            'viernes' => $this->t('Viernes'),
            'sábado' => $this->t('Sábado'),
            'domingo' => $this->t('Domingo'),
          ],
          '#default_value' => $slot ? $slot->day_of_week : 'lunes',

        ];
      }

      // Campo para fecha específica (solo si es specific_date).
      if ($recurrence_type === 'specific_date') {
        $form['slots']['slot'][$i]['fields']['specific_date'] = [
          '#type' => 'date',
          '#title' => $this->t('Fecha'),
          '#default_value' => $slot ? $slot->specific_date : '',

        ];
      }

      // Horas (siempre visibles).
      $form['slots']['slot'][$i]['fields']['start_time'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Hora de Inicio'),
        '#default_value' => $slot ? substr($slot->start_time, 0, 5) : '',

        '#size' => 10,
        '#placeholder' => 'HH:MM',
        '#description' => $this->t('Formato: HH:MM (ej: 14:00)'),
      ];

      $form['slots']['slot'][$i]['fields']['end_time'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Hora de Fin'),
        '#default_value' => $slot ? substr($slot->end_time, 0, 5) : '',

        '#size' => 10,
        '#placeholder' => 'HH:MM',
        '#description' => $this->t('Formato: HH:MM (ej: 18:00)'),
      ];

      // Botón para eliminar esta franja (solo si hay más de una).
      if ($num_slots > 1) {
        $form['slots']['slot'][$i]['remove'] = [
          '#type' => 'submit',
          '#value' => $this->t('Eliminar Franja #@num', ['@num' => $i + 1]),
          '#submit' => ['::removeSlotSubmit'],
          '#ajax' => [
            'callback' => '::updateSlotsCallback',
            'wrapper' => 'slots-wrapper',
          ],
          '#name' => 'remove_slot_' . $i,
          '#limit_validation_errors' => [],
          '#attributes' => ['class' => ['button--danger']],
        ];
      }
    }

    // Botón para agregar más franjas.
    $form['slots']['add_slot'] = [
      '#type' => 'submit',
      '#value' => $this->t('+ Agregar Franja Horaria'),
      '#submit' => ['::addSlotSubmit'],
      '#ajax' => [
        'callback' => '::updateSlotsCallback',
        'wrapper' => 'slots-wrapper',
      ],
      '#limit_validation_errors' => [],
    ];

    // Acciones.
    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $prize ? $this->t('Actualizar Premio') : $this->t('Crear Premio'),
      '#button_type' => 'primary',
    ];

    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancelar'),
      '#url' => Url::fromRoute('whatsapp_controller_functions_michelob_corona_bot.prize_list'),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  /**
   * AJAX callback para actualizar campos del formulario general.
   */
  public function updateFormFieldsCallback(array &$form, FormStateInterface $form_state)
  {
    return $form;
  }

  /**
   * AJAX callback para actualizar campos de franja según tipo.
   */
  public function updateSlotFieldsCallback(array &$form, FormStateInterface $form_state)
  {
    $trigger = $form_state->getTriggeringElement();
    $slot_index = $trigger['#parents'][2];
    return $form['slots']['slot'][$slot_index]['fields'];
  }

  /**
   * AJAX callback para actualizar el wrapper de franjas.
   */
  public function updateSlotsCallback(array &$form, FormStateInterface $form_state)
  {
    return $form['slots'];
  }

  /**
   * Submit handler para agregar franja.
   */
  public function addSlotSubmit(array &$form, FormStateInterface $form_state)
  {
    $num_slots = $form_state->get('num_slots');
    $form_state->set('num_slots', $num_slots + 1);
    $form_state->setRebuild();
  }

  /**
   * Submit handler para eliminar franja.
   */
  public function removeSlotSubmit(array &$form, FormStateInterface $form_state)
  {
    $trigger = $form_state->getTriggeringElement();
    $slot_index = $trigger['#parents'][2];

    $slots = $form_state->getValue(['slots', 'slot']);
    unset($slots[$slot_index]);
    $slots = array_values($slots);

    $form_state->setValue(['slots', 'slot'], $slots);
    $form_state->set('num_slots', count($slots));
    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state)
  {
    $stock = $form_state->getValue(['prize', 'stock']);
    $prize_type = $form_state->getValue(['prize', 'prize_type']);

    // Validar stock.
    if ($stock < 0) {
      $form_state->setErrorByName('prize][stock', $this->t('El stock debe ser mayor o igual a 0.'));
    }

    // Validar que no exista otro premio DEFAULT activo con la misma categoría.
    $active = $form_state->getValue(['prize', 'active']);
    $prize_category = $form_state->getValue(['prize', 'prize_category']);

    if (in_array($prize_type, ['default', 'boletos_partidos']) && $active && empty($prize_category)) {
      $form_state->setErrorByName('prize][prize_category', $this->t('La categoría es obligatoria para este tipo de premio.'));
    }

    if ($prize_type === 'default' && $active) {
      $prize_id = $form_state->getValue(['prize', 'prize_id']);

      if (!empty($prize_category) && strtoupper($prize_category) !== 'OXXO') {
        $query = \Drupal::database()->select('michelob_corona_bot_prize', 'p');
        $query->fields('p', ['id']);
        $query->condition('prize_type', 'default');
        $query->condition('prize_category', $prize_category);
        $query->condition('active', 1);

        if (!empty($prize_id)) {
          $query->condition('id', $prize_id, '<>');
        }

        $existing = $query->execute()->fetchField();

        if ($existing) {
          $form_state->setErrorByName('prize][prize_category', $this->t('Ya existe un premio por defecto activo para la categoría seleccionada (@category). Solo se permite uno por categoría.', ['@category' => $prize_category]));
        }
      }
    }

    // Validar códigos postales si el modo es específico.
    $postal_code_mode = $form_state->getValue(['postal_codes', 'postal_code_mode']);
    if ($postal_code_mode === 'specific') {
      $has_selected = FALSE;
      $postalCodesGrouped = $this->prizeService->getAllPostalCodesGroupedByCity();
      if (!empty($postalCodesGrouped)) {
        foreach (array_keys($postalCodesGrouped) as $cityName) {
          $cityValues = $form_state->getValue(['postal_codes', 'postal_code_ids', $cityName, 'codes']) ?? [];
          if (!empty(array_filter($cityValues))) {
            $has_selected = TRUE;
            break;
          }
        }
      }
      if (!$has_selected) {
        $form_state->setErrorByName('postal_codes', $this->t('Debe seleccionar al menos un código postal cuando elige la opción de códigos postales específicos.'));
      }
    }

    // Los premios de consolación y DEFAULT no requieren validación de franjas.
    if ($prize_type === 'consolacion' || $prize_type === 'default') {
      return;
    }

    $slots = $form_state->getValue(['slots', 'slot']) ?? [];

    // Validar que haya al menos una franja para premios que lo requieran (mega, boletos_partidos, club_tada, premio_leyenda).
    if (in_array($prize_type, ['mega', 'boletos_partidos', 'club_tada', 'premio_leyenda'])) {
      if (empty($slots)) {
        $form_state->setErrorByName('slots', $this->t('Debe agregar al menos una franja horaria para este tipo de premio.'));
        return;
      }
    }

    // Validar cada franja.
    foreach ($slots as $i => $slot) {
      $recurrence_type = $slot['recurrence_type'];
      $start_time = $slot['fields']['start_time'] . ':00';
      $end_time = $slot['fields']['end_time'] . ':00';

      // Validar campos requeridos.
      if (empty($slot['fields']['start_time'])) {
        $form_state->setErrorByName("slots][slot][$i][fields][start_time", $this->t('La hora de inicio es obligatoria.'));
      }
      if (empty($slot['fields']['end_time'])) {
        $form_state->setErrorByName("slots][slot][$i][fields][end_time", $this->t('La hora de fin es obligatoria.'));
      }
      if ($recurrence_type === 'specific_date' && empty($slot['fields']['specific_date'])) {
        $form_state->setErrorByName("slots][slot][$i][fields][specific_date", $this->t('La fecha es obligatoria.'));
      }

      // Validar formato de hora.
      if (!preg_match('/^\d{2}:\d{2}$/', $slot['fields']['start_time'])) {
        $form_state->setErrorByName("slots][slot][$i][fields][start_time", $this->t('Formato de hora inválido. Use HH:MM'));
      }
      if (!preg_match('/^\d{2}:\d{2}$/', $slot['fields']['end_time'])) {
        $form_state->setErrorByName("slots][slot][$i][fields][end_time", $this->t('Formato de hora inválido. Use HH:MM'));
      }

      // Validar hora fin > hora inicio.
      if ($start_time >= $end_time) {
        $form_state->setErrorByName("slots][slot][$i][fields][end_time", $this->t('La hora de fin debe ser mayor que la hora de inicio.'));
        continue;
      }

      // Preparar datos para validación de solapamiento.
      $slotData = [
        'recurrence_type' => $recurrence_type,
        'start_time' => $start_time,
        'end_time' => $end_time,
        'day_of_week' => $slot['fields']['day_of_week'] ?? NULL,
        'specific_date' => $slot['fields']['specific_date'] ?? NULL,
        'prize_id' => $form_state->getValue(['prize', 'prize_id']),
      ];

      // Excluir la franja actual si estamos editando.
      $excludeSlotId = $slot['slot_id'] ?? NULL;

      // Validar solapamiento.
      $validation = $this->prizeSlotService->validateOverlap($slotData, $excludeSlotId);

      if (!$validation['valid']) {
        $conflicts = $validation['conflicts'];
        $conflictMessages = [];

        foreach ($conflicts as $conflict) {
          $conflictPrize = $this->prizeService->getPrizeById($conflict->prize_id);
          $conflictMessages[] = $this->t('Premio: @name (@type, @time)', [
            '@name' => $conflictPrize->name,
            '@type' => $conflict->recurrence_type === 'daily' ? 'Diaria' :
            ($conflict->recurrence_type === 'weekly' ? 'Semanal - ' . $conflict->day_of_week :
            'Fecha específica - ' . $conflict->specific_date),
            '@time' => substr($conflict->start_time, 0, 5) . ' - ' . substr($conflict->end_time, 0, 5),
          ]);
        }

        $form_state->setErrorByName("slots][slot][$i", $this->t('Esta franja se solapa con las siguientes franjas existentes:<br>- @conflicts', [
          '@conflicts' => implode('<br>- ', $conflictMessages),
        ]));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state)
  {
    $prizeId = $form_state->getValue(['prize', 'prize_id']);
    $prizeData = [
      'name' => $form_state->getValue(['prize', 'name']),
      'description' => $form_state->getValue(['prize', 'description']),
      'bot_display_text' => $form_state->getValue(['prize', 'bot_display_text']) ?? '',
      'stock' => $form_state->getValue(['prize', 'stock']),
      'max_wins_per_user' => $form_state->getValue(['prize', 'max_wins_per_user']),
      'active' => $form_state->getValue(['prize', 'active']) ? 1 : 0,
      'prize_type' => $form_state->getValue(['prize', 'prize_type']) ?? '',
      'prize_category' => $form_state->getValue(['prize', 'prize_category']) ?? '',
      'postal_code_mode' => $form_state->getValue(['postal_codes', 'postal_code_mode']) ?? 'all',
    ];

    // Crear o actualizar premio.
    if ($prizeId) {
      $result = $this->prizeService->updatePrize($prizeId, $prizeData);
      if ($result) {
        $this->messenger()->addStatus($this->t('Premio actualizado exitosamente.'));
      }
      else {
        $this->messenger()->addError($this->t('Error al actualizar el premio. Verifique que las migraciones de base de datos estén aplicadas (drush updb -y).'));
        return;
      }
    }
    else {
      $prizeId = $this->prizeService->createPrize($prizeData);
      if ($prizeId) {
        $this->messenger()->addStatus($this->t('Premio creado exitosamente.'));
      }
      else {
        // Intentar diagnosticar por qué falló.
        $schema = \Drupal::database()->schema();
        if (!$schema->fieldExists('michelob_corona_bot_prize', 'postal_code_mode')) {
          $this->messenger()->addError($this->t('Error crítico: La base de datos no está actualizada. Falta la columna "postal_code_mode". Ejecute "drush updb -y".'));
        }
        else {
          $this->messenger()->addError($this->t('Error al crear el premio. Consulte los logs de Drupal (Comportamiento > Informes > Mensajes de registro recientes) para más detalles.'));
        }
        return;
      }
    }

    // Guardar códigos postales.
    if ($prizeId) {
      $postalCodeMode = $prizeData['postal_code_mode'];
      if ($postalCodeMode === 'specific') {
        // Recopilar IDs de CPs seleccionados de todos los grupos de ciudades.
        $postalCodesGrouped = $this->prizeService->getAllPostalCodesGroupedByCity();
        $selectedIds = [];
        foreach (array_keys($postalCodesGrouped) as $cityName) {
          $cityValues = $form_state->getValue(['postal_codes', 'postal_code_ids', $cityName, 'codes']) ?? [];
          foreach ($cityValues as $pcId => $value) {
            if ($value) {
              $selectedIds[] = $pcId;
            }
          }
        }
        $this->prizeService->savePostalCodes($prizeId, $selectedIds);
      }
      else {
        // Modo 'all': limpiar la tabla pivot.
        $this->prizeService->savePostalCodes($prizeId, []);
      }
    }

    // Gestionar franjas horarias.
    if ($prizeId) {
      // Obtener franjas existentes.
      $existingSlots = $this->prizeSlotService->getSlotsByPrize($prizeId);
      $existingSlotIds = array_column($existingSlots, 'id');

      // Premios CONSOLACION y DEFAULT: auto-crear franja daily 00:00–23:59.
      if ($prizeData['prize_type'] === 'consolacion' || $prizeData['prize_type'] === 'default') {
        // Eliminar todas las franjas existentes.
        foreach ($existingSlotIds as $existingId) {
          $this->prizeSlotService->deleteSlot($existingId);
        }
        // Crear franja automática todo el día.
        $this->prizeSlotService->createSlot([
          'prize_id' => $prizeId,
          'recurrence_type' => 'daily',
          'start_time' => '00:00:00',
          'end_time' => '23:59:00',
          'active' => 1,
        ]);
      }
      else {
        // Lógica normal para otros tipos de premio.
        $slots = $form_state->getValue(['slots', 'slot']) ?? [];
        $processedSlotIds = [];

        foreach ($slots as $slot) {
          $slotData = [
            'prize_id' => $prizeId,
            'recurrence_type' => $slot['recurrence_type'],
            'start_time' => $slot['fields']['start_time'] . ':00',
            'end_time' => $slot['fields']['end_time'] . ':00',
            'day_of_week' => $slot['fields']['day_of_week'] ?? NULL,
            'specific_date' => $slot['fields']['specific_date'] ?? NULL,
            'active' => 1,
          ];

          $slotId = $slot['slot_id'] ?? NULL;

          if ($slotId && in_array($slotId, $existingSlotIds)) {
            // Actualizar franja existente.
            $this->prizeSlotService->updateSlot($slotId, $slotData);
            $processedSlotIds[] = $slotId;
          }
          else {
            // Crear nueva franja.
            $newSlotId = $this->prizeSlotService->createSlot($slotData);
            if ($newSlotId) {
              $processedSlotIds[] = $newSlotId;
            }
          }
        }

        // Desactivar franjas que fueron eliminadas.
        foreach ($existingSlotIds as $existingId) {
          if (!in_array($existingId, $processedSlotIds)) {
            $this->prizeSlotService->deleteSlot($existingId);
          }
        }
      }
    }

    // Redirigir a la lista.
    $form_state->setRedirect('whatsapp_controller_functions_michelob_corona_bot.prize_list');
  }

}
