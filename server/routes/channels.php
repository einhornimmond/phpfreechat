<?php

include_once 'container/users.php';
include_once 'container/channels.php';
include_once 'container/channels-op.php';
include_once 'container/channels-ban.php';
include_once 'container/messages.php';

/**
 * Returns channel list
 */
$app->get('/channels[/]', function ($req, $res) {
  $res = $res->withStatus(501);
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write('returns the channel list');
  return $res;
});

/**
 * Returns channel data or 404
 */
$app->get('/channels/{cid}[/]', function ($req, $res, $cid) {
  $res = $res->withStatus(501);
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write('returns channel data of '.$cid);
  return $res;
});

/**
 * List users on a channel
 */
$app->get('/channels/{cid}/users[/]', function ($req, $res, $cid) {
  $res = $res->withStatus(200);
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write(json_encode(Container_channels::getChannelUsers($cid)));
  return $res;
});

/**
 * Join a channel
 */
$app->put('/channels/{cid}/users/{uid}', function ($req, $res, $cid, $uid) {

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

  // run garbage collector to purge old timeout message
  Container_users::runGC();

  // check this user is online
  if (!Container_users::checkUserExists($uid)) {
    $res = $res->withStatus(400); // User is not connected
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write('{ "error": "User is not connected" }');
    return $res;
  }

  // check the user name is not banished or not on this channel
  // do not allow the join if he is banned and he is not already online
  $isban = false;
  $name   = Container_users::getUserData($uid, 'name');
  $isjoin = Container_channels::checkChannelUser($cid, $uid);
  if (!$isjoin and Container_channels_ban::isBan($cid, $name)) {
    $baninfo = Container_channels_ban::getBanInfo($cid, $name);
    $isban = true;
  }
  // check if the user is banned from this channel (from the hook)
  if (!$isban and !$isjoin and isset($GLOBALS['pfc_hooks']['pfc.isban'])) {
    foreach ($GLOBALS['pfc_hooks']['pfc.isban'] as $hook) {
      $login   = Container_users::getUserData($uid)->name;
      $channel = $cid; // todo: replace this by the channel fullname
      $baninfo = $hook($login, $channel, $uid, $cid);
      $isban = ($baninfo !== false);
    }
  }
  if ($isban) {
    $res = $res->withStatus(403);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write(GetPfcError(40305, array('baninfo' => $baninfo))); // You have been banished from this channel
    return $res;
  }
  
  if (!Container_users::joinChannel($uid, $cid)) {
    $res = $res->withStatus(200); // User already joined the channel
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write(json_encode(array(
      'users' => Container_channels::getChannelUsers($cid, true),
      'op'    => Container_channels_op::getOpList($cid),      
    )));
    return $res;
  } else {
    // check if the user is an operator on this channel (from the hook)
    $isop = false;
    if (isset($GLOBALS['pfc_hooks']['pfc.isop'])) {
      foreach ($GLOBALS['pfc_hooks']['pfc.isop'] as $hook) {
        $login   = Container_users::getUserData($uid)->name;
        $channel = $cid; // todo: replace this by the channel fullname
        $isop = $hook($login, $channel, $uid, $cid);
      }
    }
    
    // first is op ? first connected user on the channel is an operator
    if ($GLOBALS['first_is_op'] and count(Container_channels::getChannelUsers($cid)) == 1) {
      $isop = Container_channels_op::addOp($cid, $uid);
    }
    
    if ($isop) {
      Container_channels_op::addOp($cid, $uid);
    }
    
    // post a join message
    // when a join message is sent, body contains user's data and the "op" flag
    $body = array('userdata' => Container_users::getUserData($uid),
                  'op'       => $isop);
    $msg = Container_messages::postMsgToChannel($cid, $uid, $body, 'join');
    
    $res = $res->withStatus(201); // User joined the channel
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write(json_encode(array(
      'users' => Container_channels::getChannelUsers($cid, true),
      'op'    => Container_channels_op::getOpList($cid),
    )));
    return $res;
  }

  return $res;
});

/**
 * Leave a channel
 * or is kicked from a channel
 */
$app->delete('/channels/{cid}/users/{uid}', function ($req, $res, $cid, $uid) {
  
  // check user acces
  session_start();
  if (!isset($_SESSION['userdata']) or !isset($_SESSION['userdata']['id'])) {
    $res = $res->withStatus(401); // Need to authenticate
    return $res;
  }
  $online_uid = $_SESSION['userdata']['id'];
  
  // this is a kick ?
  $isakick = ($uid !== $online_uid);

  // check if the kick is allowed
  if ($isakick) {
    // check operator rights of $online_uid
    if (!Container_channels_op::isOp($cid, $online_uid)) {
      $res = $res->withStatus(403);
      $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
      $res->getBody()->write(GetPfcError(40304)); // You are not allowed to kick because you don't have op rights
      return $res;
    }
  }
  // check this trargeted user is online on the channel
  if (!Container_channels::checkChannelUser($cid, $uid)) {
    $res = $res->withStatus(404); // User is not connected
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write(GetPfcError(40401)); // User is not connected to the channel
    return $res;
  }

  if ($isakick) {
    // this is a kick ?
    $reason = pfc_param($req, 'reason');
    
    // post a kick message
    $msg = Container_messages::postMsgToChannel($cid, $online_uid, array('target' => $uid, 'reason' => $reason), 'kick');
    
    // remove the targeted user from the channel (must be executed after postMsgToChannel)
    Container_users::leaveChannel($uid, $cid);

    // success code
    $res = $res->withStatus(200);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    // why not blank data ? 
    // $res->getBody()->write(json_encode(Container_channels::getChannelUsers($cid, true)));
    return $res;
  } else {
    // this is not a kick

    // post a leave message
    $msg = Container_messages::postMsgToChannel($cid, $online_uid, $uid, 'leave');
    
    // user leave the channel
    Container_users::leaveChannel($uid, $cid);
    
    // success code
    $res = $res->withStatus(200);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    // why not blank data ? 
    //$res->getBody()->write(json_encode(Container_channels::getChannelUsers($cid, true)));
    return $res;
  }


  return $res;
});

/**
 * Post a message on a channel
 */
$app->post('/channels/{cid}/msg[/]', function ($req, $res, $cid) {  

  // check user acces
  session_start();
  if (!isset($_SESSION['userdata']) or !isset($_SESSION['userdata']['id'])) {
    $res = $res->withStatus(401); // Need to authenticate
    return $res;
  }
  $uid = $_SESSION['userdata']['id'];
  
  // check this user is online
  if (!Container_users::checkUserExists($uid)) {
    $res = $res->withStatus(400); // User is not connected
    return $res;
  }

  // check this user has joined the channel
  if (!Container_channels::checkChannelUser($cid, $uid)) {
    $res = $res->withStatus(403); // You have to join channel before post a message
    return $res;
  }
 
  // check that request content contains a message
  $data = json_decode((string)$req->getBody());
  if (!$data or !is_string($data)) {
    $res = $res->withStatus(400); // Wrong message format
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write('{ "error": "Wrong message format (must be a JSON string)" }');
    return $res;
  }

  // post the message
  $http_result = Container_messages::postMsgToChannel($cid, $uid, $data);
  $http_status = 201;
  
  $res = $res->withStatus($http_status);
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write($http_result);
  return $res;
});
