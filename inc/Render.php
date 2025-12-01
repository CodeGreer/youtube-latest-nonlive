<?php namespace YTLNL;

class Render {
  public static function init() {
    add_shortcode('yt_latest_nonlive', [__CLASS__, 'shortcode']);
  }
  public static function shortcode($atts): string {
    $a = shortcode_atts([
      'channel' => get_option('ytlnl_channel_id',''),
      'width' => '560',
      'height' => '315',
      'responsive' => '1',
      'class' => '',
    ], $atts, 'yt_latest_nonlive');

    if (!$a['channel']) return '';

    $id = Finder::latest($a['channel']);
    if (!$id) {
      return (int) get_option('ytlnl_fallback_mode',2) === 2
        ? '<div class="ytlnl-empty" role="status">No recent non-live video found.</div>'
        : '';
    }

    $iframe = sprintf(
      '<iframe width="%d" height="%d" loading="lazy" src="https://www.youtube-nocookie.com/embed/%s" title="YouTube video" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>',
      intval($a['width']), intval($a['height']), esc_attr($id)
    );
    if ($a['responsive'] === '1') {
      return '<div class="ytlnl-embed '.esc_attr($a['class']).'" style="position:relative;padding-bottom:56.25%;height:0;overflow:hidden;">'
        . str_replace(
            ['width="'.$a['width'].'"', 'height="'.$a['height'].'"'],
            ['width="100%"', 'height="100%" style="position:absolute;top:0;left:0;"'],
            $iframe
          )
        . '</div>';
    }
    return '<div class="ytlnl-embed '.esc_attr($a['class']).'">'.$iframe.'</div>';
  }
}
