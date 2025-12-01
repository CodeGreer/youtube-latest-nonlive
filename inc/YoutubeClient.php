<?php namespace YTLNL;

use Google\Client;
use Google\Service\YouTube;

class YoutubeClient {
  public static function client(): Client {
    $c = new Client();
    $c->setApplicationName('YT Latest Non-Live');
    $c->setScopes(['https://www.googleapis.com/auth/youtube.readonly']);
    $c->setAccessType('offline');
    $c->setIncludeGrantedScopes(true);
    $c->setPrompt('consent');
    $c->setRedirectUri( admin_url('admin-post.php?action=ytlnl_oauth_cb') );

    $id = defined('YTLNL_GOOGLE_ID') ? YTLNL_GOOGLE_ID : (get_option('ytlnl_client_id') ?: '');
    $secret = defined('YTLNL_GOOGLE_SECRET') ? YTLNL_GOOGLE_SECRET : (get_option('ytlnl_client_secret') ?: '');
    $c->setClientId($id);
    $c->setClientSecret($secret);

    $refresh = Crypto::decrypt( get_option('ytlnl_refresh_token') );
    if ($refresh) {
      $c->fetchAccessTokenWithRefreshToken($refresh);
    }
    return $c;
  }

  public static function service(): YouTube {
    return new YouTube( self::client() );
  }

  public static function store_tokens_from_code(string $code): bool {
    $client = self::client();
    $token = $client->fetchAccessTokenWithAuthCode($code);
    if (!empty($token['error'])) return false;
    $refresh = $client->getRefreshToken();
    if ($refresh) {
      update_option('ytlnl_refresh_token', Crypto::encrypt($refresh), false);
      return true;
    }
    return false;
  }

  public static function uploads_playlist_id(string $channelId): ?string {
    $svc = self::service();
    $resp = $svc->channels->listChannels('contentDetails', ['id'=>$channelId]);
    $items = $resp->getItems();
    if (!$items) return null;
    return $items[0]->getContentDetails()->getRelatedPlaylists()->getUploads() ?: null;
  }

  public static function recent_from_playlist(string $playlistId, int $max=10): array {
    $svc = self::service();
    $resp = $svc->playlistItems->listPlaylistItems('contentDetails', ['playlistId'=>$playlistId, 'maxResults'=>$max]);
    $ids = [];
    foreach ($resp->getItems() as $it) $ids[] = $it->getContentDetails()->getVideoId();
    return $ids;
  }

  public static function videos_details(array $ids, array $parts=['snippet','liveStreamingDetails','contentDetails']): array {
    if (!$ids) return [];
    $svc = self::service();
    $resp = $svc->videos->listVideos(implode(',', $parts), ['id'=>implode(',', $ids)]);
    $out = [];
    foreach ($resp->getItems() as $v) $out[$v->getId()] = json_decode(json_encode($v), true);
    return $out;
  }
}
