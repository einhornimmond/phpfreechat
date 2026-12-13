<?php

include_once 'container/users.php';

$app->get('/auth', function ($req, $res) {
  // run garbage collector
  Container_users::runGC();

  // check if a user session already exists
  session_start();
  if (isset($_SESSION['userdata']) and isset($_SESSION['userdata']['id'])) {
    
    // if user has been timeouted (network problem)
    $uid = $_SESSION['userdata']['id'];
    $uid = Container_users::generateUid($uid); // needed to recreate directories
    if (!Container_users::checkUserExists($uid)) {
      Container_users::setUserData($uid, $_SESSION['userdata']);
    }
    Container_users::setIsAlive($uid);
    
    $res = $res->withStatus(200); // , 'User authenticated'
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write(json_encode($_SESSION['userdata']));
    return $res;
  } 

  // check if the login is defined by the hook
  $login = '';
  if (isset($GLOBALS['pfc_hooks']['pfc.before.auth'])) {
    foreach ($GLOBALS['pfc_hooks']['pfc.before.auth'] as $hook) {
      $login = $hook();
      // the hook can return a response (ex: redirection to a SSO)
      if ($login instanceof \Psr\Http\Message\ResponseInterface) {
        return $login;
      }
      $login = trim((string)$login);
    }
  }
  
  // check if a login/password has been set
  // allow Pfc-Authorization header because Authorization can be disabled by reverse proxy
  $auth = $req->getHeaderLine('Authorization') ?
    $req->getHeaderLine('Authorization') :
    ($req->getHeaderLine('Pfc-Authorization') ? $req->getHeaderLine('Pfc-Authorization') : '');
  if (!$auth and $login == '') {
    $res = $res->withStatus(403);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res = $res->withHeader('Pfc-WWW-Authenticate', 'Basic realm="Authentication"');
    $res->getBody()->write(GetPfcError(40301)); // "Need authentication"
    return $res;
  }
  if ($auth) {
    // decode basic http auth header
    $auth = explode(' ', $auth);
    $auth = explode(':', (string)base64_decode(array_pop($auth)), 2);
    if (!isset($auth[0]) || trim($auth[0]) == '') {
      $res = $res->withStatus(400);
      $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
      $res->getBody()->write('{ "error": "Login is missing" }');
      return $res;
    }
    $login    = trim($auth[0]);
    $password = isset($auth[1]) ? $auth[1] : '';
  }
  
  // filter login with hooks
  if (isset($GLOBALS['pfc_hooks']['pfc.filter.login'])) {
    foreach ($GLOBALS['pfc_hooks']['pfc.filter.login'] as $filter) {
      $login = trim((string)$filter($login));
    }
    if ($login == '') {
      $res = $res->withStatus(400);
      $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
      $res->getBody()->write('{ "error": "Bad characters used in login" }');
      return $res;
    }
  }

  // check login/password
  if ($login and Container_indexes::getIndex('users/name', $login)) {
    $res = $res->withStatus(403);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res = $res->withHeader('Pfc-WWW-Authenticate', 'Basic realm="Authentication"');
    $res->getBody()->write(GetPfcError(40302)); // "Login already used"
    return $res;
  } else if ($login) {
    $uid = Container_users::generateUid();
    $udata = array(
      'id'       => $uid,
      'name'     => $login,
//      'email'    => (isset($req['params']['email']) and $req['params']['email']) ? $req['params']['email'] : (string)rand(1,10000),
      'role'     => 'user',
    );
    Container_users::setUserData($uid, $udata);
    $_SESSION['userdata'] = $udata;
    Container_users::setIsAlive($uid);
    
    $res = $res->withStatus(200);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write(json_encode($_SESSION['userdata']));
    return $res;
  } else {
    $res = $res->withStatus(403);
    $res = $res->withHeader('Pfc-WWW-Authenticate', 'Basic realm="Authentication"');
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write(GetPfcError(40303)); // "Wrong credentials"
    return $res;
  }

  return $res;
});

$app->delete('/auth', function ($req, $res) {

  // check if session exists
  session_start();
  if (!isset($_SESSION['userdata']) or !isset($_SESSION['userdata']['id'])) {
    $res = $res->withStatus(200);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write('{ "error": "Already disconnected" }');    
    return $res;
  }
  
  // store userdata in a cache in order to return it later
  $ud = $_SESSION['userdata'];

  // logout
  $_SESSION['userdata'] = array();
  session_destroy();

  // return ok and the user data
  $res = $res->withStatus(201);
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write(json_encode($ud));

  return $res;
});
