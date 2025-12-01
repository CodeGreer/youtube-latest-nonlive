<?php namespace YTLNL;

class Finder {
  public const TRANSIENT_KEY = 'ytlnl_latest_%s';

  public static function latest(string $channelId, array $opts=[]): ?string {
    $ttl = max(60, intval($opts['cache_ttl'] ?? get_option('ytlnl_cache_ttl', 600)));
    $key = sprintf(self::TRANSIENT_KEY, $channelId);

    $cached = get_transient($key);
    if ($cached !== false) return $cached ?: null;

    $uploads = YoutubeClient::uploads_playlist_id($channelId);
    if (!$uploads) return self::neg($key, $ttl);

    $scan = min(50, max(1, intval($opts['scan_limit'] ?? get_option('ytlnl_scan_limit',10))));
    $ids  = YoutubeClient::recent_from_playlist($uploads, $scan);
    if (!$ids) return self::neg($key, $ttl);

    $details = YoutubeClient::videos_details($ids);
    $excludeShorts = (bool) ($opts['exclude_shorts'] ?? get_option('ytlnl_exclude_shorts', false));

    foreach ($ids as $id) {
      $v = $details[$id] ?? null; if (!$v) continue;
      $broadcast = $v['snippet']['liveBroadcastContent'] ?? 'none';
      if ($broadcast !== 'none') continue;
      if ($excludeShorts && self::is_short($v['contentDetails']['duration'] ?? '')) continue;
      set_transient($key, $id, $ttl);
      return $id;
    }
    return self::neg($key, $ttl);
  }

  private static function neg(string $key, int $ttl): ?string {
    set_transient($key, '', min($ttl, 300)); // negative cache
    return null;
  }

  private static function is_short(string $iso): bool {
    if (!preg_match('/PT(?:(\d+)M)?(?:(\d+)S)?/i', $iso, $m)) return false;
    $m = array_pad($m, 3, 0);
    return (intval($m[1])*60 + intval($m[2])) <= 60;
  }
}
