<?php

namespace Antropomorf\FluentCrm;

use Antropomorf\ContactForm\GdprRepository;
use FluentCrm\App\Models\Lists;
use FluentCrm\App\Models\Subscriber;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * When enabled on the GDPR tab, contacts added in FluentCRM's admin (Add Contact or any import) become customers on the chosen list.
 * Their status stays whatever the admin chose.
 *
 * @package Antropomorf\FluentCrm
 */
class AdminContactDefaults
{
	private const ADD_CONTACT_ROUTE = '/fluent-crm/v2/subscribers';

	public function __construct()
	{
		add_action('plugins_loaded', [$this, 'register']);
	}

	public function register(): void
	{
		if (!defined('FLUENTCRM')) {
			return;
		}

		add_filter('rest_request_before_callbacks', [$this, 'prepareAddContact'], 10, 3);
		// Fires for every import, even a silent one; imports have no filter before insert.
		add_action('fluentcrm_contacts_imported_bulk', [$this, 'applyToImported']);
	}

	/**
	 * Sets type and list on Add Contact's own request, so FluentCRM creates the contact that way.
	 *
	 * @param mixed $response
	 * @param array $handler
	 * @param \WP_REST_Request $request
	 * @return mixed
	 */
	public function prepareAddContact($response, $handler, $request)
	{
		if (
			$request->get_method() !== 'POST'
			|| untrailingslashit($request->get_route()) !== self::ADD_CONTACT_ROUTE
			|| !GdprRepository::areAdminContactsCustomers()
			|| Subscriber::where('email', sanitize_email((string) $request->get_param('email')))->exists()
		) {
			return $response;
		}

		$request->set_param('contact_type', 'customer');
		$listId = self::listId();
		if ($listId) {
			$request->set_param('lists', array_unique(array_merge((array) $request->get_param('lists'), [$listId])));
		}

		return $response;
	}

	/**
	 * @param Subscriber[]|Subscriber $subscribers Newly inserted contacts.
	 */
	public function applyToImported($subscribers): void
	{
		if (!GdprRepository::areAdminContactsCustomers()) {
			return;
		}

		// do_action() passes a one-object array as the object itself.
		$subscribers = $subscribers instanceof Subscriber ? [$subscribers] : (array) $subscribers;
		if (!$subscribers) {
			return;
		}

		Subscriber::whereIn('id', array_map(fn($subscriber) => (int) $subscriber->id, $subscribers))->update(['contact_type' => 'customer']);

		$listId = self::listId();
		foreach ($subscribers as $subscriber) {
			$subscriber->contact_type = 'customer';
			// An import that tags "Do not contact" has already stripped the contact's lists.
			if ($listId && !DoNotContact::isTagged($subscriber)) {
				$subscriber->attachLists([$listId]);
			}
		}
	}

	private static function listId(): int
	{
		$list = Lists::find(GdprRepository::getAdminContactsListId());
		return $list ? (int) $list->id : 0;
	}
}
