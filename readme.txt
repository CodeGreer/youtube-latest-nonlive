=== YouTube – Latest Non-Live ===
Contributors: codegreer
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 0.4.0
License: GPLv2 or later
Tags: youtube, video, embed

Shows the most recent non-live YouTube upload for a channel using an API key (no OAuth). Filters out livestreams and Shorts by default.

== Description ==
Shortcode:
[yt_latest_nonlive]
Options:
layout="embed|thumb|link|json"
target="_blank"
class="..."
max_width="800"
ratio="16:9"
align="content|full"

Settings in Settings → YouTube Latest:
• API Key
• Channel ID (UC…)
• Max results (scan depth)
• Exclude live/upcoming (on)
• Include Shorts (off)
• Cache TTL (seconds)

== Changelog ==
= 0.4.0 =
* MVP: embeds with aspect-ratio, live/shorts filtering, cache & rate-limit.

