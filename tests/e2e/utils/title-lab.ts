import { testsCli } from './debug-log';

/**
 * Test-only title lab (tests/e2e/fixtures/title-lab.php, SPEC §12): `on` copies it into the tests
 * site's mu-plugins; `off` removes it, the option `perftitle_lab` and every `_perftitle_lab` meta.
 */
export function titleLab( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-seo-title-testing/tests/e2e/fixtures/title-lab.php wp-content/mu-plugins/perftitle-title-lab.php'
			: `rm -f wp-content/mu-plugins/perftitle-title-lab.php; wp option delete perftitle_lab; wp eval 'delete_post_meta_by_key( "_perftitle_lab" );'; true`
	);
}
