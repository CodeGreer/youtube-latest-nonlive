<?php namespace YTLNL;

class OAuth {
  public static function init() {
    add_action('admin_post_ytlnl_oauth_cb', [__CLASS__, 'callback']);
    add_action('admin_post_ytlnl_disconnect', [__CLASS__, 'disconnect']);
  }
  public static function auth_url(): string {
    return YoutubeClient::client()->createAuthUrl();
  }
  public static function callback() {
    if (! current_user_can('manage_options')) wp_die('Unauthorized');
    if (isset($_GET['code'])) {
      $ok = YoutubeClient::store_tokens_from_code(sanitize_text_field($_GET['code']));
      wp_redirect( admin_url('admin.php?page=ytlnl&connected='.($ok?'1':'0')) ); exit;
    }
    wp_redirect( admin_url('admin.php?page=ytlnl&connected=0') ); exit;
  }
  public static function disconnect() {
    if ( ! wp_verify_nonce($_GET['_wpnonce'] ?? '', 'ytlnl_disconnect') ) wp_die('Bad nonce');
    delete_option('ytlnl_refresh_token');
    wp_redirect( admin_url('admin.php?page=ytlnl&connected=0') ); exit;
  }
}
