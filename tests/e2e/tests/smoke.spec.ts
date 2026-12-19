import { test, expect } from '@playwright/test';
import { watchAdminJsErrors } from '../utils/admin-js-errors';
import { expectNoPhpErrors } from '../utils/php-errors';
import { createRestClient } from '../utils/rest';
import { ensureTaxesEnabled } from '../utils/provisioning';
import { CUSTOMS_SETTINGS_PATH } from '../utils/customs-rules';

// Located by the stable data-plugin attribute, so the check survives locale
// changes. QIT unpacks the slug-wrapped zip and wp-env mounts the checkout
// directory, and both yield this folder name.
const PLUGIN_FILE =
	'customs-fees-for-woocommerce/customs-fees-for-woocommerce.php';

test.describe( 'Smoke', () => {
	test( 'wp-admin loads with no fatal PHP errors', async ( { page } ) => {
		await page.goto( 'wp-admin/' );
		await expectNoPhpErrors( page );
		await expect( page.locator( '#wpadminbar' ) ).toBeVisible();
	} );

	test( 'the plugin is active', async ( { page } ) => {
		await page.goto( 'wp-admin/plugins.php' );
		await expectNoPhpErrors( page );

		// wp_plugin_update_rows() adds a second row with the same data-plugin
		// (tr.plugin-update-tr) whenever an update is available, which the
		// Woo: header makes likely on any run behind the published version.
		const row = page.locator(
			`tr[data-plugin="${ PLUGIN_FILE }"]:not(.plugin-update-tr)`
		);
		await expect( row ).toHaveCount( 1 );
		await expect( row ).toHaveClass( /\bactive\b/ );
	} );

	test( 'the Customs Fees settings section renders', async ( {
		context,
		page,
	} ) => {
		const rest = await createRestClient( context );
		try {
			await ensureTaxesEnabled( rest );
		} finally {
			await rest.dispose();
		}

		const expectNoAdminJsErrors = watchAdminJsErrors( page );
		await page.goto( CUSTOMS_SETTINGS_PATH );
		await expectNoPhpErrors( page );
		await expect( page.locator( '.cfwc-add-rule' ) ).toBeVisible();
		await expect( page.locator( '#cfwc_rules' ) ).toHaveCount( 1 );
		// No built-in presets, so no preset loader without a third-party template.
		await expect( page.locator( '.cfwc-preset-loader' ) ).toHaveCount( 0 );
		// The permanent rates notice takes the preset loader's place: one
		// notice, not dismissible, with the official sources and the guide.
		// Located by link targets, so the check survives locale changes.
		const ratesNotice = page.locator( '.cfwc-rates-notice' );
		await expect( ratesNotice ).toHaveCount( 1 );
		await expect( ratesNotice ).toBeVisible();
		await expect( ratesNotice.locator( '.notice-dismiss' ) ).toHaveCount( 0 );
		for ( const href of [
			'https://hts.usitc.gov/',
			'https://ustr.gov/',
			'https://www.cbp.gov/trade',
		] ) {
			await expect(
				ratesNotice.locator( `a[href="${ href }"]` )
			).toHaveCount( 1 );
		}
		await expect( ratesNotice.locator( 'a' ) ).toHaveCount( 4 );
		expectNoAdminJsErrors();
	} );
} );
