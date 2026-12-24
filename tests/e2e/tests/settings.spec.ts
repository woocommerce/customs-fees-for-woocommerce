import { test, expect } from '@playwright/test';
import { watchAdminJsErrors } from '../utils/admin-js-errors';
import { expectNoPhpErrors } from '../utils/php-errors';
import { createRestClient } from '../utils/rest';
import { ensureTaxesEnabled } from '../utils/provisioning';
import { expectSettingsSaved, saveButton } from '../utils/wc-settings';
import {
	CUSTOMS_SETTINGS_PATH,
	IMPORT_DUTY_RULE,
	getRules,
	setRules,
} from '../utils/customs-rules';

const RULE_LABEL = 'E2E Settings Rule';

// Values a shop manager can store (sanitize_text_field() keeps quotes) that
// would add a data-audit-cfwc attribute if admin.js put them into an HTML
// attribute unescaped.
const QUOTED_RULE = {
	label: 'x" data-audit-cfwc="LABEL',
	hs_code_pattern: '61" data-audit-cfwc="HS',
	rule_id: 'rid" data-audit-cfwc="RID',
};

// Shown in the rules table when no rule is saved (rules-section.php).
const EMPTY_RULES_TEXT =
	'No rules configured. Click "Add New Rule" to create your first rule.';

// Set once ensureTaxesEnabled() has passed its disposable-store check.
// Playwright runs afterEach even when beforeEach throws, so without this a
// refused store would still have its rules emptied.
let storeClaimed = false;

test.describe( 'Customs rules editor', () => {
	test.beforeEach( async ( { context, page } ) => {
		const rest = await createRestClient( context );
		try {
			await ensureTaxesEnabled( rest );
		} finally {
			await rest.dispose();
		}
		storeClaimed = true;
		await setRules( page, [] );
	} );

	test.afterEach( async ( { page } ) => {
		if ( storeClaimed ) {
			await setRules( page, [] );
			storeClaimed = false;
		}
	} );

	test( 'the rules screen has no preset loader and shows the empty-state text', async ( {
		page,
	} ) => {
		const expectNoAdminJsErrors = watchAdminJsErrors( page );
		await page.goto( CUSTOMS_SETTINGS_PATH );
		await expectNoPhpErrors( page );

		// The plugin ships no presets, so the loader only renders when a
		// third party adds templates through cfwc_preset_templates.
		await expect( page.locator( '.cfwc-preset-loader' ) ).toHaveCount( 0 );
		await expect( page.locator( '#cfwc-preset-select' ) ).toHaveCount( 0 );
		await expect(
			page.locator( '#cfwc-rules-tbody tr.no-rules' )
		).toHaveText( EMPTY_RULES_TEXT );
		// page.goto() waits for the load event, so admin.js's ready handlers
		// have run by now.
		expectNoAdminJsErrors();
	} );

	test( 'a rule added in the editor persists after Save changes', async ( {
		page,
	} ) => {
		const expectNoAdminJsErrors = watchAdminJsErrors( page );
		await page.goto( CUSTOMS_SETTINGS_PATH );
		await expectNoPhpErrors( page );

		// The editor row is built by assets/js/admin.js; if the admin script
		// did not load (e.g. a 404 on admin.min.js) this click does nothing
		// and the next assertion fails.
		await page.locator( '.cfwc-add-rule' ).click();
		const editor = page.locator( 'tr.cfwc-rule-editing' );
		await expect( editor ).toBeVisible();

		// Fields are addressed by data-field, the attribute the editor's save
		// handler itself reads. The country selects are select2-enhanced: the
		// native <select> is visually hidden, and the handler reads it with
		// jQuery .val(), so set it directly.
		await editor.locator( '[data-field="label"]' ).fill( RULE_LABEL );
		await editor
			.locator( 'select[data-field="from_country"]' )
			.selectOption( 'CN', { force: true } );
		await editor
			.locator( 'select[data-field="to_country"]' )
			.selectOption( 'DE', { force: true } );
		await editor
			.locator( 'select[data-field="type"]' )
			.selectOption( 'percentage' );
		await editor.locator( '[data-field="rate"]' ).fill( '5' );
		await editor.locator( '.cfwc-save-rule' ).click();

		// Saving the row only updates the hidden #cfwc_rules field; nothing is
		// persisted until the WooCommerce settings form is submitted.
		await expect( editor ).toHaveCount( 0 );
		await expect( saveButton( page ) ).toBeEnabled();
		await saveButton( page ).click();
		await expectSettingsSaved( page );

		const stored = await getRules( page );
		expect( stored ).toHaveLength( 1 );
		expect( stored[ 0 ] ).toMatchObject( {
			label: RULE_LABEL,
			from_country: 'CN',
			to_country: 'DE',
			type: 'percentage',
			rate: 5,
		} );
		expect( stored[ 0 ].rule_id ).toMatch( /^rule_/ );

		// getRules() reloaded the screen; the server-rendered table shows it.
		await expect( page.locator( '#cfwc-rules-tbody' ) ).toContainText(
			RULE_LABEL
		);
		expectNoAdminJsErrors();
	} );

	test( 'rule values with quotes stay inside the editor inputs', async ( {
		page,
	} ) => {
		await setRules( page, [
			{
				...IMPORT_DUTY_RULE,
				match_type: 'hs_code',
				label: QUOTED_RULE.label,
				hs_code_pattern: QUOTED_RULE.hs_code_pattern,
				rule_id: QUOTED_RULE.rule_id,
			},
			IMPORT_DUTY_RULE,
		] );

		const expectNoAdminJsErrors = watchAdminJsErrors( page );
		await page.goto( CUSTOMS_SETTINGS_PATH );
		await expectNoPhpErrors( page );
		const injected = page.locator( '[data-audit-cfwc]' );

		// Edit row of the quoted rule: each value stays in its input, whole.
		await page.locator( '.cfwc-edit-rule[data-index="0"]' ).click();
		const editor = page.locator( 'tr.cfwc-rule-editing' );
		await expect( editor ).toBeVisible();
		await expect( editor.locator( '[data-field="label"]' ) ).toHaveValue(
			QUOTED_RULE.label
		);
		await expect(
			editor.locator( '[data-field="hs_code_pattern"]' )
		).toHaveValue( QUOTED_RULE.hs_code_pattern );
		await expect( editor.locator( '[data-field="rule_id"]' ) ).toHaveValue(
			QUOTED_RULE.rule_id
		);
		await expect( injected ).toHaveCount( 0 );

		// Edit row of the other rule: the quoted rule_id reaches it through
		// the "base includes" option list.
		await page.goto( CUSTOMS_SETTINGS_PATH );
		await page.locator( '.cfwc-edit-rule[data-index="1"]' ).click();
		await expect( editor ).toBeVisible();
		const options = editor.locator(
			'select[data-field="base_includes"] option'
		);
		await expect( options ).toHaveCount( 1 );
		await expect( options ).toHaveAttribute( 'value', QUOTED_RULE.rule_id );
		await expect( options ).toHaveText( QUOTED_RULE.label );
		await expect( injected ).toHaveCount( 0 );
		expectNoAdminJsErrors();
	} );
} );
