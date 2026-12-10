import { expect, type Page } from '@playwright/test';

// The plugin's admin script, and not another plugin's assets/js/admin.js.
// The folder name is the one smoke.spec.ts uses: QIT unpacks the zip and
// wp-env mounts the checkout into this folder. wp-env loads admin.js
// (SCRIPT_DEBUG on), QIT loads admin.min.js.
const ADMIN_SCRIPT =
	/\/customs-fees-for-woocommerce\/assets\/js\/admin(\.min)?\.js/;

/**
 * Collect console errors and uncaught exceptions that come from the plugin's
 * admin script. Call it before page.goto(), then call the returned function to
 * assert that none were collected.
 *
 * Only console messages of type "error" count. jQuery Migrate prints
 * deprecation warnings with admin.js in their stack, and those are not errors.
 *
 * @param page Playwright page to watch.
 */
export const watchAdminJsErrors = ( page: Page ) => {
	const errors: string[] = [];

	page.on( 'console', ( message ) => {
		if (
			message.type() === 'error' &&
			ADMIN_SCRIPT.test( message.location().url )
		) {
			errors.push( `console: ${ message.text() }` );
		}
	} );

	page.on( 'pageerror', ( error ) => {
		if ( ADMIN_SCRIPT.test( error.stack ?? '' ) ) {
			errors.push( `uncaught: ${ error.message }` );
		}
	} );

	return () => {
		expect( errors, 'Expected no errors from the admin script' ).toEqual(
			[]
		);
	};
};
