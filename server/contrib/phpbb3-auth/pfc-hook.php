<?php
/**
 * phpfreechat auth hook used for a "ticket" based authentication
 * see also auth.php
 */

$GLOBALS['pfc_hooks']['pfc.before.auth'][5] = function ($app, $req, $res) {
  return function () use ($app, $req, $res) {
    $uri  = $req->getUri();
    $url  = $uri->getScheme().'://'.$uri->getAuthority();
    $path = $uri->getPath();
    $ticket = pfc_param($req, 'ticket');
    if (!$ticket) {
      // redirect to sso
      return $res->withStatus(302)->withHeader('Location', dirname($path).'/contrib/phpbb3-auth/auth.php?service='.$url.$path);
    } else {
      // ticket received
      return file_get_contents($url.dirname($path).'/contrib/phpbb3-auth/auth.php?cmd=servicevalidate&ticket='.urlencode($ticket));
    }
  };
};
