<?php

include_once 'container/users.php';
include_once 'container/channels-op.php';

/**
 * Returns the :cid channel operators list (list of :uid)
 */
$app->get('/channels/{cid}/op[/]', function ($req, $res, $cid) {  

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
    $res = $res->withStatus(403); // You have to join channel
    return $res;
  }
  
  // get the operators on $cid
  $ops = Container_channels_op::getOpList($cid);
  
  $res = $res->withStatus(200);
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write(json_encode($ops));
  return $res;
});

/**
 * Tells if :uid is operator on :cid
 */
$app->get('/channels/{cid}/op/{uid}', function ($req, $res, $cid, $uid) {  

  // check user acces
  session_start();
  if (!isset($_SESSION['userdata']) or !isset($_SESSION['userdata']['id'])) {
    $res = $res->withStatus(401); // Need to authenticate
    return $res;
  }
  $online_uid = $_SESSION['userdata']['id'];

  // check this user is online
  if (!Container_users::checkUserExists($online_uid)) {
    $res = $res->withStatus(400); // User is not connected
    return $res;
  }

  // check this user has joined the channel
  if (!Container_channels::checkChannelUser($cid, $online_uid)) {
    $res = $res->withStatus(403); // You have to join channel
    return $res;
  }
  
  // check if requested $uid is op on $cid
  $op = Container_channels_op::isOp($cid, $uid);
  if ($op) {
    $res = $res->withStatus(200);
  } else {
    $res = $res->withStatus(404);
  }
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write(json_encode($op));
  return $res;
});


/**
 * Adds :uid to the operator list on :cid channel
 * (only operators are allowed to add another op)
 */
$app->put('/channels/{cid}/op/{uid}', function ($req, $res, $cid, $uid) {  

  // check user acces
  session_start();
  if (!isset($_SESSION['userdata']) or !isset($_SESSION['userdata']['id'])) {
    $res = $res->withStatus(401); // Need to authenticate
    return $res;
  }
  $online_uid = $_SESSION['userdata']['id'];

  // check this user is online
  if (!Container_users::checkUserExists($online_uid)) {
    $res = $res->withStatus(400); // User is not connected
    return $res;
  }

  // check this user is an operator on this channel
  if (!Container_channels_op::isOp($cid, $online_uid)) {
    $res = $res->withStatus(403); // You have to be an operator to give op to other user
    return $res;
  }

  // check the new operator in online on this channel
  if (!Container_channels::checkChannelUser($cid, $uid)) {
    $res = $res->withStatus(404); 
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write(GetPfcError(40401)); // User is not connected to the channel
    return $res;
  }

  // check the new operator is not yet an operator on this channel
  if (Container_channels_op::isOp($cid, $uid)) {
    $res = $res->withStatus(400);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write(GetPfcError(40003)); // User is already an operator on this channel
    return $res;
  }

  // add $uid user as a $cid channel operator
  $ok = Container_channels_op::addOp($cid, $uid);
  if ($ok) {
    $res = $res->withStatus(200);
    // notification to other connected user of this new operator
    Container_messages::postMsgToChannel($cid, $online_uid, $uid, 'op');
  } else {
    $res = $res->withStatus(500);
  }
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write(json_encode($ok));
  return $res;
});

/**
 * Removes :uid from the operator list on :cid channel
 * (only operators are allowed to remove other op)
 */
$app->delete('/channels/{cid}/op/{uid}', function ($req, $res, $cid, $uid) {  

  // check user acces
  session_start();
  if (!isset($_SESSION['userdata']) or !isset($_SESSION['userdata']['id'])) {
    $res = $res->withStatus(401); // Need to authenticate
    return $res;
  }
  $online_uid = $_SESSION['userdata']['id'];

  // check this user is online
  if (!Container_users::checkUserExists($online_uid)) {
    $res = $res->withStatus(400); // User is not connected
    return $res;
  }

  // check this user is an operator on this channel
  if (!Container_channels_op::isOp($cid, $online_uid)) {
    $res = $res->withStatus(403); // You have to be an operator to give op to other user
    return $res;
  }

  // check the destination user is an operator on this channel
  if (!Container_channels_op::isOp($cid, $uid)) {
    $res = $res->withStatus(400);
    $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
    $res->getBody()->write(GetPfcError(40002)); // This user is not an operator on the channel
    return $res;
  }
  
  // removes $uid user as a $cid channel operator
  $ok = Container_channels_op::rmOp($cid, $uid);
  if ($ok) {
    $res = $res->withStatus(200);
    // notification to other connected user of this removed operator
    Container_messages::postMsgToChannel($cid, $online_uid, $uid, 'deop');
  } else {
    $res = $res->withStatus(500);
  }
  $res = $res->withHeader('Content-Type', 'application/json; charset=utf-8');
  $res->getBody()->write(json_encode($ok));
  return $res;
});

