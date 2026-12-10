<?php

namespace Antropomorf\ContactForm;

use Antropomorf\Forms\Menu;
use Antropomorf\PageQr\AdminColumn;
use FluentCrm\App\Models\Lists;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Registers the "Contact Forms" and "GDPR" tabs onto amrf_forms_tabs (see
 * Forms\Menu, the shared "Forms" page). Each tab has its own option and
 * option group, so the save capability can differ per tab.
 *
 * @package Antropomorf\ContactForm
 */
class Provider
{
	private const OPTION_GROUP = 'amrf_contact_form_group';
	private const GDPR_OPTION_GROUP = 'amrf_gdpr_group';

	/** Internal Settings API page slugs — never shown as an admin menu item. */
	private const CONTACT_PAGE_SLUG = 'amrf-forms-contact';
	private const GDPR_PAGE_SLUG = 'amrf-forms-gdpr';

	public function __construct()
	{
		add_filter('amrf_forms_tabs', [$this, 'registerTabs']);
		add_action('admin_enqueue_scripts', [$this, 'enqueueQrStyle']);

		// wp-admin/options.php requires manage_options unless a group lowers it; only the GDPR tab is for editors.
		add_filter('option_page_capability_' . self::GDPR_OPTION_GROUP, function () {
			return 'edit_theme_options';
		});
	}

	/**
	 * @param array $tabs Tabs registered so far by other callbacks on this filter.
	 * @return array Tabs with 'contact-forms' and 'gdpr' appended.
	 */
	public function registerTabs(array $tabs): array
	{
		$tabs['contact-forms'] = [
			'label' => __('Contact Forms', 'amrf-admin'),
			'option_group' => self::OPTION_GROUP,
			'page_slug' => self::CONTACT_PAGE_SLUG,
			'show_reset' => false,
			'register' => [$this, 'registerContactFormsFields'],
			// Site-wide form, spam and FluentForm baseline settings: administrators only.
			'capability' => 'manage_options',
		];

		$tabs['gdpr'] = [
			'label' => __('GDPR', 'amrf-admin'),
			'option_group' => self::GDPR_OPTION_GROUP,
			'page_slug' => self::GDPR_PAGE_SLUG,
			'show_reset' => false,
			'register' => [$this, 'registerGdprFields'],
		];

		return $tabs;
	}

	/**
	 * Called via the 'contact-forms' tab's 'register' callback, on admin_init.
	 *
	 * @return void
	 */
	public function registerContactFormsFields(): void
	{
		register_setting(self::OPTION_GROUP, Repository::OPTION_NAME, [Repository::class, 'sanitize']);

		add_settings_section('contact_form_section', '', '__return_false', self::CONTACT_PAGE_SLUG);

		add_settings_field(
			'default_contact_form_id',
			__('Default Contact Form', 'amrf-admin'),
			[$this, 'renderDefaultContactFormField'],
			self::CONTACT_PAGE_SLUG,
			'contact_form_section'
		);
		add_settings_field(
			'contact_shortcut_slug',
			__('Contact Shortcut', 'amrf-admin'),
			[$this, 'renderContactShortcutField'],
			self::CONTACT_PAGE_SLUG,
			'contact_form_section',
			['label_for' => Repository::OPTION_NAME . '_contact_shortcut_slug']
		);
		add_settings_field(
			'enable_consistent_styling',
			__('Apply Consistent Contact Form Styling', 'amrf-admin'),
			[$this, 'renderConsistentStylingField'],
			self::CONTACT_PAGE_SLUG,
			'contact_form_section'
		);
		add_settings_field(
			'altcha_enabled',
			__('Enable ALTCHA Spam Protection', 'amrf-admin'),
			[$this, 'renderAltchaEnabledField'],
			self::CONTACT_PAGE_SLUG,
			'contact_form_section'
		);
		add_settings_field(
			'apply_fluentform_baseline',
			__('Apply Recommended FluentForm Settings', 'amrf-admin'),
			[$this, 'renderApplyFluentFormBaselineField'],
			self::CONTACT_PAGE_SLUG,
			'contact_form_section'
		);
	}

	/**
	 * Called via the 'gdpr' tab's 'register' callback, on admin_init.
	 *
	 * @return void
	 */
	public function registerGdprFields(): void
	{
		register_setting(self::GDPR_OPTION_GROUP, GdprRepository::OPTION_NAME, [GdprRepository::class, 'sanitize']);

		// No section title needed — the tab itself is already labeled "GDPR".
		add_settings_section('gdpr_section', '', '__return_false', self::GDPR_PAGE_SLUG);

		add_settings_field(
			'contact_form_ids',
			__('Contact Forms Subject to Retention', 'amrf-admin'),
			[$this, 'renderContactFormIdsField'],
			self::GDPR_PAGE_SLUG,
			'gdpr_section'
		);
		add_settings_field(
			'retention_days',
			__('Delete submissions after this many days', 'amrf-admin'),
			[$this, 'renderRetentionDaysField'],
			self::GDPR_PAGE_SLUG,
			'gdpr_section'
		);
		if (defined('FLUENTCRM')) {
			add_settings_field(
				'admin_contacts_as_customers',
				__('Contacts Added in the Admin', 'amrf-admin'),
				[$this, 'renderAdminContactsField'],
				self::GDPR_PAGE_SLUG,
				'gdpr_section'
			);
		}
	}

	/**
	 * @return array<int, object{id: int, title: string}> Every FluentForm
	 *         form that actually exists and is published, id ascending. []
	 *         if FluentForm itself isn't installed/active.
	 */
	private function getPublishedForms(): array
	{
		if (!shortcode_exists('fluentform')) {
			return [];
		}

		global $wpdb;
		return $wpdb->get_results(
			"SELECT id, title FROM {$wpdb->prefix}fluentform_forms WHERE status = 'published' ORDER BY id ASC"
		);
	}

	public function renderDefaultContactFormField(): void
	{
		$forms = $this->getPublishedForms();
		$current = Repository::getDefaultContactFormId();
		$id = Repository::OPTION_NAME . '_default_contact_form_id';
		$name = Repository::OPTION_NAME . '[default_contact_form_id]';

		if (empty($forms)) {
			echo '<p class="description">' . esc_html__('No FluentForm forms found.', 'amrf-admin') . '</p>';
			return;
		}

		printf('<select id="%1$s" name="%2$s">', esc_attr($id), esc_attr($name));
		printf('<option value="0" %1$s>%2$s</option>', selected($current, 0, false), esc_html__('None', 'amrf-admin'));
		foreach ($forms as $form) {
			printf(
				'<option value="%1$d" %2$s>%3$s (ID: %1$d)</option>',
				$form->id,
				selected($current, $form->id, false),
				esc_html($form->title)
			);
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__('The form the sitewide "#contact" link/button opens in a lightbox, on any page the active theme doesn\'t choose one for itself. "None" disables the lightbox on pages without such a choice.', 'amrf-admin') . '</p>';
	}

	public function renderContactShortcutField(): void
	{
		// Also catches what no save reports, such as a new domain.
		Shortcut::syncQr();

		$slug = Shortcut::slug();
		printf(
			'<code>%1$s</code><input type="text" id="%2$s" name="%3$s" value="%4$s" class="regular-text" />',
			esc_html(trailingslashit(home_url())),
			esc_attr(Repository::OPTION_NAME . '_contact_shortcut_slug'),
			esc_attr(Repository::OPTION_NAME . '[contact_shortcut_slug]'),
			esc_attr($slug)
		);
		echo '<p class="description">' . esc_html__('An address that opens the front page with the contact form in a lightbox, e.g. for print. Like a page slug, it must not be used by any page or post, and new pages can\'t take it. Needs a Default Contact Form. Leave empty to turn off.', 'amrf-admin') . '</p>';

		$file = Shortcut::qrFile();
		if ($file !== '') {
			echo '<p>' . AdminColumn::thumbnail($file, Shortcut::url($slug)) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in thumbnail().
		}
	}

	public function enqueueQrStyle(): void
	{
		global $plugin_page;

		if ($plugin_page === Menu::PAGE_SLUG) {
			AdminColumn::enqueueStyle();
		}
	}

	/**
	 * Same .switch/.slider markup as Settings\Manager::renderCheckbox().
	 *
	 * @return void
	 */
	public function renderConsistentStylingField(): void
	{
		$enabled = Repository::isConsistentStylingEnabled();
		$name = Repository::OPTION_NAME . '[enable_consistent_styling]';
		$submitted_name = Repository::OPTION_NAME . '[enable_consistent_styling_submitted]';

		printf('<input type="hidden" name="%s" value="1" />', esc_attr($submitted_name));
		printf(
			'<label class="switch"><input type="checkbox" name="%1$s" value="1" %2$s /><span class="slider round"></span></label><p class="description">%3$s</p>',
			esc_attr($name),
			checked($enabled, true, false),
			esc_html__('Maps FluentForm\'s own color/border-radius variables to this site\'s theme colors and applies additional styling fixes, on every FluentForm on the site.', 'amrf-admin')
		);
	}

	/**
	 * On by default — exists only to let a site opt out in favor of its own
	 * spam protection.
	 *
	 * @return void
	 */
	public function renderAltchaEnabledField(): void
	{
		$enabled = Repository::isAltchaEnabled();
		$name = Repository::OPTION_NAME . '[altcha_enabled]';
		$submitted_name = Repository::OPTION_NAME . '[altcha_enabled_submitted]';

		printf('<input type="hidden" name="%s" value="1" />', esc_attr($submitted_name));
		printf(
			'<label class="switch"><input type="checkbox" name="%1$s" value="1" %2$s /><span class="slider round"></span></label><p class="description">%3$s</p>',
			esc_attr($name),
			checked($enabled, true, false),
			esc_html__('Adds invisible, no-configuration spam protection to every FluentForm on the site. Turn off if this site already handles spam protection another way (e.g. its own plugin).', 'amrf-admin')
		);
	}

	/**
	 * One-shot action, not a persisted setting — always renders unchecked;
	 * checking it overwrites FluentForm's own Global Settings on save (see
	 * FluentFormBaseline::apply()).
	 *
	 * @return void
	 */
	public function renderApplyFluentFormBaselineField(): void
	{
		if (!shortcode_exists('fluentform')) {
			echo '<p class="description">' . esc_html__('FluentForm is not active.', 'amrf-admin') . '</p>';
			return;
		}

		$name = Repository::OPTION_NAME . '[apply_fluentform_baseline]';
		$submitted_name = Repository::OPTION_NAME . '[apply_fluentform_baseline_submitted]';

		printf('<input type="hidden" name="%s" value="1" />', esc_attr($submitted_name));
		printf(
			'<label class="switch"><input type="checkbox" name="%1$s" value="1" /><span class="slider round"></span></label><p class="description">%2$s</p>',
			esc_attr($name),
			esc_html__('Overwrites FluentForm\'s own Global Settings → Miscellaneous on save, regardless of their current values: enables IP logging (as proof of consent), turns form view analytics off, enables honeypot and token-based spam protection, disables the classic-editor button and auto tab-index, and enables no-conflict mode. Also writes FluentForm\'s default validation messages (e.g. "This field is required") in the site language, so they no longer follow the saving admin\'s own language. Also renames form ID 1 to "Kontaktformulär", replaces its fields with this site\'s baseline set (name, email, a required message field), and applies this site\'s baseline confirmation message and email notification to it. On a local site (WP_ENVIRONMENT_TYPE "local") where FluentSMTP is active but has no connections yet, also adds an SMTP connection to Mailhog (port 1025) using this site\'s own domain as the sender address, and sets it as the default connection. Existing FluentSMTP connections are never changed. A one-time action, not a saved setting — resets to off after saving.', 'amrf-admin')
		);
		printf(
			'<p class="description">%s</p>',
			esc_html__('With FluentCRM active, every published form also gets the newsletter checkbox and a FluentCRM feed to the "Nyhetsbrev" list (single opt-in, never force-subscribing), plus name and email fields if it lacks them, and is added to the forms subject to retention. Other forms keep their own fields. Meant for a first setup, before the forms are customized.', 'amrf-admin')
		);
	}

	/**
	 * Same "_submitted" marker + checkbox-list markup as
	 * SiteSettings\Provider::renderPageListField().
	 *
	 * @return void
	 */
	public function renderContactFormIdsField(): void
	{
		$forms = $this->getPublishedForms();
		$selected = GdprRepository::getContactFormIds();
		$field_name = GdprRepository::OPTION_NAME . '[contact_form_ids]';
		$submitted_name = GdprRepository::OPTION_NAME . '[contact_form_ids_submitted]';

		printf('<input type="hidden" name="%s" value="1" />', esc_attr($submitted_name));

		if (empty($forms)) {
			echo '<p class="description">' . esc_html__('No FluentForm forms found.', 'amrf-admin') . '</p>';
			return;
		}

		echo '<div class="menu-items-container">';
		foreach ($forms as $form) {
			printf(
				'<div class="menu-item-checkbox"><input type="checkbox" name="%1$s[]" value="%2$d" %3$s /><label>%4$s <code>(ID: %2$d)</code></label></div>',
				esc_attr($field_name),
				$form->id,
				checked(in_array((int) $form->id, $selected, true), true, false),
				esc_html($form->title)
			);
		}
		echo '</div>';
		echo '<p class="description">' . esc_html__('The daily retention cleanup and personal-data export/erase requests only ever touch these forms.', 'amrf-admin') . '</p>';
	}

	public function renderRetentionDaysField(): void
	{
		// Raw string, not getRetentionDays()'s absint() — unset must render
		// blank, not "0".
		$days = GdprRepository::getSettings()['retention_days'];
		$id = GdprRepository::OPTION_NAME . '_retention_days';
		$name = GdprRepository::OPTION_NAME . '[retention_days]';

		printf(
			'<input type="number" id="%1$s" name="%2$s" value="%3$s" min="0" class="small-text" /><p class="description">%4$s</p>',
			esc_attr($id),
			esc_attr($name),
			esc_attr($days),
			esc_html__('Blank or 0 = keep forever.', 'amrf-admin')
		);
	}

	public function renderAdminContactsField(): void
	{
		$settings = GdprRepository::getSettings();
		$name = GdprRepository::OPTION_NAME;
		$list_id = $name . '_admin_contacts_list_id';
		$current = (int) $settings['admin_contacts_list_id'];

		printf('<input type="hidden" name="%s[admin_contacts_as_customers_submitted]" value="1" />', esc_attr($name));
		printf(
			'<label class="switch"><input type="checkbox" name="%1$s[admin_contacts_as_customers]" value="1" %2$s /><span class="slider round"></span></label><p class="description">%3$s</p>',
			esc_attr($name),
			checked($settings['admin_contacts_as_customers'], true, false),
			esc_html__('Contacts added in FluentCRM\'s admin, by hand or by import, become customers on the list below, with the status chosen when adding them. A customer who unsubscribes keeps their data; tag them "Do not contact" to strip it.', 'amrf-admin')
		);

		printf('<p><label for="%1$s">%2$s</label> <select id="%1$s" name="%3$s[admin_contacts_list_id]">', esc_attr($list_id), esc_html__('List:', 'amrf-admin'), esc_attr($name));
		printf('<option value="0" %1$s>%2$s</option>', selected($current, 0, false), esc_html__('None', 'amrf-admin'));
		foreach (Lists::orderBy('title')->get() as $list) {
			printf(
				'<option value="%1$d" %2$s>%3$s</option>',
				(int) $list->id,
				selected($current, (int) $list->id, false),
				esc_html($list->title)
			);
		}
		echo '</select></p>';
	}
}
