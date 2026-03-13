<?php

/**
 * @file
 * Michelob Corona Bot Trivia.
 */

use Drupal\co_150_core\Controller\ContentController;
use Drupal\co_150_core\Controller\ParagraphController;

/**
 * Michelob Corona Bot Trivia.
 *
 * @var Drupal\co_150_core\Controller\ContentController;
 */
$trivia = new ContentController('trivia_entity', 'Trivia', 'Crear Trivia');
$trivia->addField('trivia_title', 'string', 'Título de la trivia');
$trivia->addField('trivia_description', 'string', 'Descripción');

$categoriaTrivia['allowed_values'] = [
  'general' => 'General',
  'reto_leyendas' => 'Reto Leyendas',
];
$trivia->addField('categoria', 'str_list', 'Categoría', 'Seleccionar categoría de la trivia', 1, 'node', FALSE, NULL, $categoriaTrivia);

// Answers.
$answers = new ParagraphController('trivia_answer', 'Respuestas de trivia', 'Respuestas para la trivia');
$answers->addParagraphField('trivia_answer_text', 'string', 'Respuesta');
$answers->addParagraphField('trivia_answer_correct', 'checkbox', 'Selecione si es la respuesta correcta.');

// Questions.
$questions = new ParagraphController('trivia_question', 'Pregunta de trivia', 'Pregunta de la trivia');
$questions->addParagraphField('trivia_question_text', 'string', 'Pregunta');
$questions->addParagraph('trivia_question_answer', [
  $answers->getMachineName(),
], 'Respuestas', 'Crea las respuestas para la pregunta', -1, FALSE, 'paragraph');

$trivia->addParagraph('trivia_question_answer', [
  $questions->getMachineName(),
], 'Preguntas/Respuestas', 'Crea las pregunstas y respuestas', -1, FALSE, 'node');
