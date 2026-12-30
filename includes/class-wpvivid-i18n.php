<?php
if (!defined('WPVIVID_PLUGIN_DIR')){
    die;
}
/**
 * Define the internationalization functionality
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @link       https://wpvivid.com
 * @since      0.9.1
 *
 * @package    wpvivid
 * @subpackage wpvivid/includes
 */

/**
 * Define the internationalization functionality.
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @since      0.9.1
 * @package    wpvivid
 * @subpackage wpvivid/includes
 * @author     wpvivid team
 */
class WPvivid_i18n {


	/**
	 * Load the plugin text domain for translation.
	 *
	 * 
	 */
	public function load_plugin_textdomain() {

        $locale = function_exists('determine_locale') ? determine_locale() : get_locale();
        if ($locale === 'ru_RU') {
            $catalog = dirname(__DIR__) . '/languages/wpvivid-backuprestore-ru_RU.mo';
            if (is_readable($catalog)) {
                unload_textdomain('wpvivid-backuprestore');
                load_textdomain('wpvivid-backuprestore', $catalog);
            }
        }

		load_plugin_textdomain(
			'wpvivid-backuprestore',
			false,
			dirname( dirname( plugin_basename( __FILE__ ) ) ) . '/languages/'
		);

	}



}
