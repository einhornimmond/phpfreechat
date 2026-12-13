<?php

/**
 * Route used to know if the skip intro (donation popup) has been checked
 */
$app->get('/skipintro', function ($req, $res) {
  
  $datadir = dirname(__FILE__).'/../data';
  $si_file = $datadir.'/skipintro';
  $res = $res->withStatus(file_exists($si_file) ? 200 : 404);

  return $res;
});

/**
 * Route called when the skip intro (donation popup) has been checked
 * Thanks to this flag, it's possible to know if we can hide or show the donation popup
 */
$app->put('/skipintro', function ($req, $res) {

  $datadir = dirname(__FILE__).'/../data';
  $si_file = $datadir.'/skipintro';
  $res = $res->withStatus(@touch($si_file) ? 200 : 500);
  
  return $res;
});

/**
 * Route used to know if rewriting rules are enable in the web server
 */
$app->get('/status', function ($req, $res) {
  
  $res = $res->withStatus(200);
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write('{ "running": true }');

  return $res;
});