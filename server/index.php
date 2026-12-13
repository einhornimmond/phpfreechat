<?php

require_once dirname(__FILE__).'/../vendor/autoload.php';
include_once dirname(__FILE__).'/config.php';

use Slim\Factory\AppFactory;
use Slim\Handlers\Strategies\RequestResponseArgs;
use Slim\Middleware\MethodOverrideMiddleware;

$app = AppFactory::create();
// route callables receive ($req, $res, ...route params) like the Slim 2 routes did
$app->getRouteCollector()->setDefaultInvocationStrategy(new RequestResponseArgs());

// Slim 2 detected the base path itself: "/x/server/index.php/..." or "/x/server/..." (rewrite rules)
$script = $_SERVER['SCRIPT_NAME'] ?? '';
$app->setBasePath(str_starts_with($_SERVER['REQUEST_URI'] ?? '', $script) ? $script : rtrim(str_replace('\\', '/', dirname($script)), '/'));

function debug($msg) {
  if (is_string($msg)) {
    file_put_contents(dirname(__FILE__).'/log/pfc.log', $msg."\n", FILE_APPEND);
  } else {
    file_put_contents(dirname(__FILE__).'/log/pfc.log', print_r($msg, true), FILE_APPEND);
  }
}

function GetPfcError($code, $extraparam = array(), $jsonformat = true) {
  $errors = array();
  $errors[40001] = "";
  $errors[40002] = "This user is not an operator on the channel";
  $errors[40003] = "User is already an operator on this channel";
  $errors[40301] = "Need authentication";
  $errors[40302] = "Login already used";
  $errors[40303] = "Wrong credentials";
  $errors[40304] = "You are not allowed to kick because you don't have op rights"; 
  $errors[40305] = "You have been banished from this channel"; 
  $errors[40306] = "You have to be an operator to banish a user";
  $errors[40401] = "User is not connected to the channel";
  if (isset($errors[$code])) {
    $e = array('error' => $errors[$code], 'errorCode' => $code);
  } else {
    $e = array('error' => 'Unknown error #'.$code, 'errorCode' => $code);
  }
  $e = array_merge($e, $extraparam);
  return $jsonformat ? json_encode($e) : $e;
}

/**
 * Same as Slim 2 $req->params($name): form body first, then query string
 */
function pfc_param($req, $name) {
  $body = $req->getParsedBody();
  return (is_array($body) && isset($body[$name])) ? $body[$name] : ($req->getQueryParams()[$name] ?? null);
}

$app->addRoutingMiddleware();
// the client sends PUT/DELETE as POST with a _METHOD field
$app->add(new MethodOverrideMiddleware());
$app->add(function ($req, $handler) use ($app) {
  // connect custom user hooks (they get the current PSR-7 request and an empty response)
  $res = $app->getResponseFactory()->createResponse();
  foreach ($GLOBALS['pfc_hooks'] as $hook_name => $hooks) {
    foreach ($hooks as $priority => $function) {
      $GLOBALS['pfc_hooks'][$hook_name][$priority] = $function($app, $req, $res);
    }
  }
  return $handler->handle($req)->withHeader('X-Powered-By', 'phpfreechat-'.$GLOBALS['pfc_version']);
});
$app->addErrorMiddleware(false, true, true);

require 'routes/auth.php';
require 'routes/channels.php';
require 'routes/channels-op.php';
require 'routes/channels-ban.php';
require 'routes/users.php';
require 'routes/utils.php';

$app->run();
