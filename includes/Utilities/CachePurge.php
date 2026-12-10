<?php

namespace Antropomorf\Utilities;

if (!defined('ABSPATH')) {
	exit;
}

// Page caches keep serving output built from an option's old value until purged; each call is a no-op without its cache plugin.
class CachePurge
{
	public static function onOptionChange(string $option): void
	{
		add_action('add_option_' . $option, [self::class, 'purgeAll']);
		add_action('update_option_' . $option, [self::class, 'purgeAll']);
	}

	public static function purgeAll(): void
	{
		do_action('litespeed_purge_all', 'amrf-site-settings');
		if (function_exists('wp_cache_clear_cache')) {
			wp_cache_clear_cache();
		}
	}

	/**
	 * Keeps the current response out of LiteSpeed Cache and WP Super Cache.
	 * @param string $reason Shown in LiteSpeed's debug log.
	 * @return void
	 */
	public static function noCache(string $reason): void
	{
		do_action('litespeed_control_set_nocache', $reason);
		if (!defined('DONOTCACHEPAGE')) {
			define('DONOTCACHEPAGE', true);
		}
	}
}
