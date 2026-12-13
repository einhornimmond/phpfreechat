<?php

include_once 'container/users.php';

/**
 * Returns users list
 */
$app->get('/users[/]', function ($req, $res) {
  $res = $res->withStatus(501);
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write('returns the users list');
  return $res;
});

/**
 * Returns user's data or 404
 */
$app->get('/users/{uid}[/]', function ($req, $res, $uid) {

  // check user acces
  session_start();
  if (!isset($_SESSION['userdata']) or !isset($_SESSION['userdata']['id'])) {
    $res = $res->withStatus(401); // Need to authenticate
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write('{ "error": "Need to authenticate" }');
    return $res;
  }

  if (!Container_users::checkUserExists($uid)) {
    $res = $res->withStatus(404);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write('{ "error": "user $uid does not exist" }');
    return $res;
  }
  
  // Only allow to get userdata if connected user is in the same channel
  if ($_SESSION['userdata']['id'] != $uid) {
    $cuser1 = Container_users::getUserChannels($uid);
    $cuser2 = Container_users::getUserChannels($_SESSION['userdata']['id']);  
    if (count(array_intersect($cuser1, $cuser2)) == 0) {
      $res = $res->withStatus(403); // Forbidden
      $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
      $res->getBody()->write('{ "error": "Forbidden" }');
      return $res;
    }
  }

  // returns user data in json
  $res = $res->withStatus(200);
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write(Container_users::getUserData($uid, null, true));
  return $res;
});

/**
 * Returns user's pending messages
 */
$app->get('/users/{uid}/pending[/]', function ($req, $res, $uid) {

  // check user acces
  session_start();
  if (!isset($_SESSION['userdata']) or !isset($_SESSION['userdata']['id'])) {
    $res = $res->withStatus(401); // Need to authenticate
    return $res;
  }
  if ($uid !== $_SESSION['userdata']['id']) {
    $res = $res->withStatus(403); // Forbidden
    return $res;
  }

  if (!Container_users::checkUserExists($uid)) {
    $res = $res->withStatus(404);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write('{ "error": "user data does not exist" }');
    return $res;
  }

  // store that user is alive
  Container_users::setIsAlive($uid);
  // run garbage collector
  Container_users::runGC();

  $res = $res->withStatus(200);
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write(Container_users::getUserMsgs($uid, true));
  return $res;
});


/**
 * Set the close flag (when a user reload or close his window)
 */
$app->put('/users/{uid}/closed', function ($req, $res, $uid) {

  // check user acces
  session_start();
  if (!isset($_SESSION['userdata']) or !isset($_SESSION['userdata']['id'])) {
    $res = $res->withStatus(401); // Need to authenticate
    return $res;
  }
  if ($uid !== $_SESSION['userdata']['id']) {
    $res = $res->withStatus(403); // Forbidden
    return $res;
  }

  if (!Container_users::checkUserExists($uid)) {
    $res = $res->withStatus(404);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write('{ "error": "user data does not exist" }');
    return $res;
  }

  // set the close flag
  Container_users::setCloseFlag($uid);

  $res = $res->withStatus(200);
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write('1');
  return $res;
});

