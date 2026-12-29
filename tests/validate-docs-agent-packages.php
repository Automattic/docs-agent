<?php
/**
 * Validate the reusable Docs Agent native package shape.
 *
 * Run: php tests/validate-docs-agent-packages.php
 */

declare( strict_types=1 );

$root = dirname( __DIR__ );

$read_json = static function ( string $path ): array {
	if ( ! is_file( $path ) ) {
		throw new RuntimeException( "Missing JSON file: {$path}" );
	}

	$data = json_decode( (string) file_get_contents( $path ), true );
	if ( ! is_array( $data ) ) {
		throw new RuntimeException( "Invalid JSON file: {$path}: " . json_last_error_msg() );
	}

	return $data;
};

$assert = static function ( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};

$expected_artifact_schemas = array(
	'docs_agent_transcript'             => 'docs-agent/transcript/v1',
	'docs_agent_change_summary'        => 'docs-agent/change-summary/v1',
	'docs_agent_verification_report'   => 'docs-agent/verification-report/v1',
	'docs_agent_drift_report'          => 'docs-agent/drift-report/v1',
	'docs_agent_completion_report'     => 'docs-agent/completion-report/v1',
	'docs_agent_workspace_publication' => 'docs-agent/workspace-publication/v1',
);

$example_path = $root . '/examples/runner-recipe.example.json';
$example      = $read_json( $example_path );
$recipe       = $read_json( $root . '/ci/docs-agent-runner-recipe.json' );
$assert( 'docs-agent/runner-recipe/v1' === ( $example['schema'] ?? null ), 'Example config must use the portable Docs Agent runner recipe schema.' );
$assert( 'OWNER/REPO' === ( $example['targetRepository'] ?? null ), 'Example config must use the portable target repository placeholder.' );
$assert( 'docs-agent/runner-recipe/v1' === ( $recipe['schema'] ?? null ), 'Runner recipe must use the portable Docs Agent runner recipe schema.' );
$expected_package_source = array(
	'repository' => 'Automattic/docs-agent',
	'revision'   => '4468e0412df5a37c167bd83c24a0ad83ace08197',
	'path'       => 'bundles/technical-docs-agent/native/technical-docs-maintenance-agent.agent.json',
	'digest'     => 'sha256-bytes-v1:1960cf3ec0420231d5a65e7bc1f244f3ec0844c7371a9e77b1a5458b80224c41',
);
foreach ( array( $recipe, $example ) as $runner_recipe ) {
	$assert( $expected_package_source === ( $runner_recipe['docsAgent']['externalPackageSource'] ?? null ), 'Runner recipes must use the immutable Docs Agent package source.' );
	$assert( 'technical-docs-maintenance-agent' === ( $runner_recipe['docsAgent']['agentSlug'] ?? null ), 'Runner recipes must use the package agent slug.' );
}

$runner_workspace = $example['runner']['workspace'] ?? array();
$assert( ! empty( $runner_workspace['enabled'] ), 'Example config must enable runner-owned workspace provisioning.' );
$assert( 'docs/agent-run' === ( $runner_workspace['branch_prefix'] ?? null ), 'Example config must declare the docs branch prefix.' );
$assert( is_file( $root . '/scripts/repair-docs-links.php' ), 'Docs link repair script must be available to consumer workflows.' );

$maintain_docs_workflow = (string) file_get_contents( $root . '/.github/workflows/maintain-docs.yml' );
foreach ( array( 'verification_commands:', 'drift_checks:', 'schema:"docs-agent/runner-recipe/v1"' ) as $required_workflow_text ) {
	$assert( str_contains( $maintain_docs_workflow, $required_workflow_text ), "maintain-docs.yml missing required text: {$required_workflow_text}" );
}
$assert( str_contains( $maintain_docs_workflow, 'recipe_json:' ), 'maintain-docs.yml must expose a portable recipe output.' );
$assert( str_contains( $maintain_docs_workflow, 'validation_dependencies:' ), 'maintain-docs.yml must expose caller-owned validation dependencies.' );
$assert( str_contains( $maintain_docs_workflow, 'validationDependencies:$validationDependencies' ), 'maintain-docs.yml must retain validation dependencies in the portable recipe.' );
$assert( str_contains( $maintain_docs_workflow, 'schema:"docs-agent/runner-recipe/v1"' ), 'maintain-docs.yml must build a portable Docs Agent recipe.' );
$assert( str_contains( $maintain_docs_workflow, 'declared_artifacts_json:' ), 'maintain-docs.yml must expose typed artifact declarations as a reusable workflow output.' );
$assert( str_contains( $maintain_docs_workflow, 'artifact_declarations<<EOF' ), 'maintain-docs.yml must prepare typed artifact declarations without caller-specific projections.' );
$assert( str_contains( $maintain_docs_workflow, 'artifact_declarations<<EOF' ), 'maintain-docs.yml must expose artifact declarations through workflow outputs.' );
$assert( str_contains( $maintain_docs_workflow, 'The host generates and stages the completion report from caller inputs, Git, and filesystem checks' ), 'maintain-docs.yml must make host-owned completion generation explicit.' );
$assert( ! str_contains( $maintain_docs_workflow, 'DOCS_AGENT_COMPLETION_REPORT' ), 'maintain-docs.yml must not request model-authored completion reports.' );

$wp_codebox_producer_revision        = '0b531ef964617185353813327a420a58cc0f5bf0';
$generic_codebox_agent_task_workflow = 'uses: Automattic/wp-codebox/.github/workflows/run-agent-task.yml@' . $wp_codebox_producer_revision;
$assert( str_contains( $maintain_docs_workflow, $generic_codebox_agent_task_workflow ), 'maintain-docs.yml must call the immutable generic Codebox agent-task workflow candidate.' );
$assert( str_contains( $maintain_docs_workflow, 'wp_codebox_release_ref: v0.65.0' ), 'maintain-docs.yml must pass the matching WP Codebox release tag.' );
$assert( str_contains( $maintain_docs_workflow, 'wp_codebox_workflow_ref: ' . $wp_codebox_producer_revision ), 'maintain-docs.yml must execute helpers from the accepted producer revision.' );

$assert( str_contains( $maintain_docs_workflow, '--arg writablePaths "$INPUT_WRITABLE_PATHS"' ), 'maintain-docs.yml must include writable paths in the portable recipe.' );
$assert( str_contains( $maintain_docs_workflow, 'contextRepositories:$contextRepositories' ), 'maintain-docs.yml must retain read-only context repositories in the portable recipe.' );
$assert( str_contains( $maintain_docs_workflow, 'bootstrapContract:$bootstrapContract' ), 'maintain-docs.yml must retain caller bootstrap criteria in the portable recipe.' );
$assert( str_contains( $maintain_docs_workflow, 'sourceDelta:$sourceDelta' ), 'maintain-docs.yml must retain caller-known bounded source deltas in the portable recipe.' );
$assert( str_contains( $maintain_docs_workflow, 'source_delta must contain at least one caller-bounded item for maintenance.' ), 'maintain-docs.yml must reject empty maintenance source deltas before execution.' );
$assert( str_contains( $maintain_docs_workflow, 'validate-docs-agent-completion.php' ), 'maintain-docs.yml must execute the Docs Agent-owned completion validator.' );
$completion_contract_revision = 'b136f9bc84e6f0ad9d5d0d5cdbb3df9c62e382e2';
$assert( str_contains( $maintain_docs_workflow, 'DOCS_AGENT_COMPLETION_CONTRACT_REVISION: ' . $completion_contract_revision ), 'maintain-docs.yml must pin the completion validator to its immutable implementation commit.' );
$assert( str_contains( $maintain_docs_workflow, 'Automattic/docs-agent/$DOCS_AGENT_COMPLETION_CONTRACT_REVISION/scripts/validate-docs-agent-completion.php' ), 'maintain-docs.yml must fetch the validator independently of native package provenance.' );
$assert( str_contains( $maintain_docs_workflow, "completion_command=\"curl --fail --silent --show-error --retry 5 --retry-all-errors --retry-max-time 120 --max-time 30 '\$contract_url' --output .codebox/validate-docs-agent-completion.php && php .codebox/validate-docs-agent-completion.php " ), 'The completion validator download must retry transient failures within bounds and run the validator only after it succeeds.' );
preg_match_all( '/^\s*(?:completion_command=")?curl .*$/m', $maintain_docs_workflow, $curl_commands );
$assert( 2 === count( $curl_commands[0] ), 'maintain-docs.yml must contain exactly the two known curl commands.' );
foreach ( $curl_commands[0] as $curl_command ) {
	foreach ( array( '--fail', '--retry', '--retry-max-time', '--max-time' ) as $flag ) {
		$assert( 1 === preg_match( '/ ' . $flag . '(?= )/', $curl_command ), "Every maintain-docs.yml curl command must set {$flag}." );
	}
}
$historical_validator = shell_exec( 'git -C ' . escapeshellarg( $root ) . ' show ' . escapeshellarg( $completion_contract_revision . ':scripts/validate-docs-agent-completion.php' ) );
$assert( is_string( $historical_validator ) && $historical_validator === file_get_contents( $root . '/scripts/validate-docs-agent-completion.php' ), 'The pinned completion validator revision must contain the current validator bytes.' );
$assert( str_contains( $maintain_docs_workflow, '$caller + [$completion]' ), 'maintain-docs.yml must keep caller drift checks separate from the completion check.' );
$assert( str_contains( $maintain_docs_workflow, '--artifact-path \'$completion_artifact_path\'' ) && ! str_contains( $maintain_docs_workflow, '--transcript-root' ), 'maintain-docs.yml must make the validator write the declared artifact without transcript parsing.' );
$assert( str_contains( $maintain_docs_workflow, 'artifact:{name:"docs_agent_completion_report",type:"DocsAgentCompletionReport",path:$path}' ), 'The mandatory completion drift check must declare the generic WP Codebox command artifact shape.' );
$assert( str_contains( $maintain_docs_workflow, 'output_projections:' ), 'maintain-docs.yml must project the bounded runner publication result.' );
$assert( str_contains( $maintain_docs_workflow, 'OPENAI_API_KEY: ${{ secrets.OPENAI_API_KEY }}' ), 'maintain-docs.yml must explicitly forward OPENAI_API_KEY to the native runner.' );
$assert( str_contains( $maintain_docs_workflow, 'ACCESS_TOKEN: ${{ secrets.PUBLISH_TOKEN }}' ), 'maintain-docs.yml must forward only an explicit PUBLISH_TOKEN; WP Codebox owns the github.token fallback.' );
$assert( ! str_contains( $maintain_docs_workflow, 'ACCESS_TOKEN: ${{ secrets.PUBLISH_TOKEN || github.token }}' ), 'maintain-docs.yml must not forward github.token as ACCESS_TOKEN, which would override minted app tokens.' );
$assert( str_contains( $maintain_docs_workflow, 'ACCESS_APP_ID: ${{ secrets.PUBLISH_APP_ID }}' ), 'maintain-docs.yml must forward PUBLISH_APP_ID as ACCESS_APP_ID.' );
$assert( str_contains( $maintain_docs_workflow, 'ACCESS_APP_PRIVATE_KEY: ${{ secrets.PUBLISH_APP_PRIVATE_KEY }}' ), 'maintain-docs.yml must forward PUBLISH_APP_PRIVATE_KEY as ACCESS_APP_PRIVATE_KEY.' );
foreach ( array( 'PUBLISH_APP_ID', 'PUBLISH_APP_PRIVATE_KEY' ) as $app_secret ) {
	$assert( preg_match( '/      ' . $app_secret . ':\n(?:        .*\n)*?        required: false/m', $maintain_docs_workflow ) === 1, "{$app_secret} must be an optional reusable-workflow secret." );
}
$assert( str_contains( $maintain_docs_workflow, 'EXTERNAL_PACKAGE_SOURCE_POLICY: ${{ secrets.EXTERNAL_PACKAGE_SOURCE_POLICY }}' ), 'maintain-docs.yml must explicitly forward the external package source policy.' );
$assert( str_contains( $maintain_docs_workflow, 'runtime_sources: ${{ needs.prepare.outputs.runtime_sources }}' ), 'maintain-docs.yml must pass its complete native runtime closure to WP Codebox.' );

/*
 * Recent source changes brief (docs-agent#200). Maintenance prompts carry the
 * source commits since the writable docs last changed, bounded to 40, and the
 * recipe records them as runner.recentSourceChanges. The jq filters are read
 * from the workflow and run against a fixture so the rendering stays tested.
 */
$workflow_filter = static function ( string $name ) use ( $maintain_docs_workflow, $assert ): string {
	$assert( 1 === preg_match( '/^ +' . preg_quote( $name, '/' ) . "='([^']*)'$/m", $maintain_docs_workflow, $match ), "maintain-docs.yml must define the {$name} jq filter." );
	return $match[1];
};
$run_jq = static function ( string $filter, $input, array $args = array() ) use ( $assert ) {
	$command = 'jq -c';
	foreach ( $args as $arg_name => $arg_value ) {
		$command .= ' --arg ' . escapeshellarg( (string) $arg_name ) . ' ' . escapeshellarg( (string) $arg_value );
	}
	$process = proc_open( $command . ' ' . escapeshellarg( $filter ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	$assert( is_resource( $process ), 'jq must be available to validate the recent source changes filters.' );
	fwrite( $pipes[0], is_string( $input ) ? json_encode( $input ) : (string) json_encode( $input, JSON_THROW_ON_ERROR ) );
	fclose( $pipes[0] );
	$stdout = (string) stream_get_contents( $pipes[1] );
	$stderr = (string) stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$assert( 0 === proc_close( $process ), "jq filter failed: {$stderr}" );
	return json_decode( $stdout, true, 512, JSON_THROW_ON_ERROR );
};
$recent_fixture       = $read_json( $root . '/tests/recent-source-changes.fixture.json' );
$ref_path_filter      = $workflow_filter( 'recent_ref_path_filter' );
$split_paths_filter   = $workflow_filter( 'recent_split_paths_filter' );
$record_filter        = $workflow_filter( 'recent_commit_record_filter' );
$merge_filter         = $workflow_filter( 'recent_changes_merge_filter' );
$render_filter        = $workflow_filter( 'recent_changes_render_filter' );
foreach ( $recent_fixture['ref_paths'] as $ref => $expected_path ) {
	$assert( $expected_path === $run_jq( $ref_path_filter, (string) $ref ), "Source ref {$ref} must strip to the directory path '{$expected_path}'." );
}
$assert( $recent_fixture['writable_paths']['expected'] === $run_jq( $split_paths_filter . ' | map(' . $ref_path_filter . ') | unique', $recent_fixture['writable_paths']['input'] ), 'Writable paths must split into docs directory paths for the since-date lookup.' );
$recent_records = array();
foreach ( $recent_fixture['api_pages'] as $api_page ) {
	$recent_records = array_merge( $recent_records, $run_jq( $record_filter, $api_page ) );
}
$merged_brief   = $run_jq( $merge_filter, $recent_records, array( 'since' => $recent_fixture['since'], 'cap' => '40' ) );
$merged_records = $merged_brief['changes'];
$assert( $recent_fixture['expected_records'] === $merged_records, 'Recent source changes must union by SHA, drop the docs boundary commit, keep user-facing commits (feat, fix, perf, non-conventional), and sort newest first.' );
$assert( $recent_fixture['expected_filtered'] === $merged_brief['filtered'], 'Recent source changes must count the dropped non-user-facing conventional commits.' );
$kept_subjects = array_column( $merged_records, 'subject' );
foreach ( array( 'release(events): v1.2.3', 'chore: bump dependencies', 'test(link-pages): cover tab order', 'refactor!: split venue service', 'ci(workflows): pin actions', 'style: format templates', 'build(deps): update lockfile', 'docs(readme): fix typo' ) as $dropped_subject ) {
	$assert( ! in_array( $dropped_subject, $kept_subjects, true ), "Non-user-facing commit '{$dropped_subject}' must be dropped from the brief." );
}
$docs_basis_args = array( 'basis' => 'docs_last_changed', 'since' => $recent_fixture['since'] );
$assert( $recent_fixture['expected_prompt'] === $run_jq( $render_filter, $merged_records, $docs_basis_args ), 'Recent source changes must render as a dated, short-SHA commit list.' );
$assert( $recent_fixture['expected_empty_prompt'] === $run_jq( $render_filter, array(), $docs_basis_args ), 'An empty recent source changes list must render the no-changes sentence.' );
$assert( $recent_fixture['expected_empty_prompt'] === $run_jq( $render_filter, array(), array( 'basis' => 'fallback_30_days', 'since' => '2026-11-05T00:00:00Z' ) ), 'The 30-day fallback must keep the docs-last-changed wording.' );
$input_prompt = $run_jq( $render_filter, $merged_records, array( 'basis' => 'input', 'since' => '2026-11-01T00:00:00Z' ) );
$assert( str_starts_with( $input_prompt, 'Source changes since 2026-11-01 (newest first).' ), 'A recent_changes_since window must render its start date in the brief heading.' );
$assert( 'No source changes since 2026-11-01.' === $run_jq( $render_filter, array(), array( 'basis' => 'input', 'since' => '2026-11-01T00:00:00Z' ) ), 'An empty recent_changes_since brief must name the window start.' );
$many_records = array();
for ( $index = 0; $index < 45; $index++ ) {
	$many_records[] = array( 'sha' => sprintf( '%040x', $index + 1 ), 'date' => sprintf( '2026-12-01T00:%02d:00Z', $index ), 'subject' => "change {$index}" );
}
$capped_records = $run_jq( $merge_filter, $many_records, array( 'since' => '', 'cap' => '40' ) )['changes'];
$assert( 40 === count( $capped_records ) && 'change 44' === $capped_records[0]['subject'], 'Recent source changes must be capped at the newest 40 commits.' );
for ( $index = 45; $index < 95; $index++ ) {
	$many_records[] = array( 'sha' => sprintf( '%040x', $index + 1 ), 'date' => sprintf( '2026-12-01T%02d:%02d:00Z', intdiv( $index, 60 ), $index % 60 ), 'subject' => "change {$index}" );
}
$backfill_records = $run_jq( $merge_filter, $many_records, array( 'since' => '', 'cap' => '80' ) )['changes'];
$assert( 80 === count( $backfill_records ) && 'change 94' === $backfill_records[0]['subject'], 'A recent_changes_since backfill must be capped at the newest 80 commits.' );
// The cap counts only kept commits (docs-agent#204): noise newer than every kept commit must not crowd them out.
$noisy_records = $many_records;
for ( $index = 0; $index < 50; $index++ ) {
	$noisy_records[] = array( 'sha' => sprintf( 'f%039x', $index + 1 ), 'date' => sprintf( '2026-12-02T00:%02d:00Z', $index ), 'subject' => "release(events): v1.{$index}.0" );
}
$noisy_brief = $run_jq( $merge_filter, $noisy_records, array( 'since' => '', 'cap' => '80' ) );
$assert( 80 === count( $noisy_brief['changes'] ) && 'change 94' === $noisy_brief['changes'][0]['subject'] && 50 === $noisy_brief['filtered'], 'The cap must apply after filtering so it counts only kept commits.' );

/*
 * Backfill window (docs-agent#202): recent_changes_since accepts an ISO 8601
 * date, a UTC datetime, or a day count; anything else fails prepare. Setting it
 * switches the cap from 40 to 80 and records basis "input".
 */
$since_filter = $workflow_filter( 'recent_changes_since_filter' );
$since_now    = (string) strtotime( '2026-12-05T12:00:00Z' );
$parse_since  = static function ( string $value ) use ( $since_filter, $since_now ): ?string {
	$process = proc_open( 'jq -r --arg now ' . escapeshellarg( $since_now ) . ' ' . escapeshellarg( $since_filter ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	fwrite( $pipes[0], (string) json_encode( $value ) );
	fclose( $pipes[0] );
	$stdout = trim( (string) stream_get_contents( $pipes[1] ) );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	return 0 === proc_close( $process ) ? $stdout : null;
};
foreach ( array(
	'2026-11-01'           => '2026-11-01T00:00:00Z',
	'2026-11-01T08:30:00Z' => '2026-11-01T08:30:00Z',
	'30d'                  => '2026-11-05T12:00:00Z',
	'1d'                   => '2026-12-04T12:00:00Z',
) as $since_input => $since_expected ) {
	$assert( $since_expected === $parse_since( (string) $since_input ), "recent_changes_since '{$since_input}' must resolve to {$since_expected}." );
}
foreach ( array( '0d', '30', 'd', '-5d', '30days', '2026-13-01', '2026-02-30', '2026-11-01T25:00:00Z', '2026-11-01T00:00:00', '2026-11-01 00:00:00Z', 'yesterday' ) as $invalid_since ) {
	$assert( null === $parse_since( $invalid_since ), "recent_changes_since '{$invalid_since}' must be rejected." );
}
$assert( str_contains( $maintain_docs_workflow, 'INPUT_RECENT_CHANGES_SINCE: ${{ inputs.recent_changes_since }}' ), 'maintain-docs.yml must pass recent_changes_since to prepare.' );
$assert( 1 === preg_match( '/^      recent_changes_since:\n(?:        .*\n)*?        default: ""$/m', $maintain_docs_workflow ), 'recent_changes_since must be an optional input that defaults to empty.' );
$assert( str_contains( $maintain_docs_workflow, "printf 'recent_changes_since must be an ISO 8601 date (2026-11-01), a UTC datetime (2026-11-01T00:00:00Z), or a positive day count such as 30d; got: %s\\n' \"\$INPUT_RECENT_CHANGES_SINCE\" >&2" ), 'An invalid recent_changes_since must fail prepare with a clear message.' );
$assert( str_contains( $maintain_docs_workflow, 'recent_changes_cap=40' ) && str_contains( $maintain_docs_workflow, 'if [ -n "$recent_changes_since" ]; then recent_changes_cap=80; fi' ), 'The brief cap must be 40 by default and 80 only when recent_changes_since is set.' );
$assert( str_contains( $maintain_docs_workflow, '--arg cap "$recent_changes_cap" "$recent_changes_merge_filter"' ), 'The merge filter must receive the selected cap.' );
foreach ( array( 'basis=input', 'basis=docs_last_changed', 'basis=fallback_30_days' ) as $basis_assignment ) {
	$assert( str_contains( $maintain_docs_workflow, $basis_assignment ), "The brief must record the window basis: {$basis_assignment}." );
}
$assert( str_contains( $maintain_docs_workflow, 'RECENT_SOURCE_CHANGES_TOKEN: ${{ github.token }}' ), 'The recent source changes brief must use the job github.token.' );
$assert( str_contains( $maintain_docs_workflow, 'if [ "$RUN_KIND" = maintenance ] && [ "$has_live_source_delta" = true ]; then' ), 'The recent source changes brief must run only for maintenance with live source delta entries.' );
$assert( str_contains( $maintain_docs_workflow, "::warning::Could not build the recent source changes brief" ) && str_contains( $maintain_docs_workflow, 'recent_source_changes=null' ), 'An API failure must warn and continue without the brief.' );
$assert( str_contains( $maintain_docs_workflow, 'completion_prompt="$completion_prompt"$\'\n\n\'"$recent_changes_prompt"' ), 'The recent source changes section must follow the completion prompt.' );
$recipe_recent_fragment = 'successRequiresPr:$successRequiresPr} + (if $recentSourceChanges == null then {} else {recentSourceChanges:$recentSourceChanges,recentSourceChangesSince:$recentSourceChangesSince,recentSourceChangesFiltered:$recentSourceChangesFiltered} end)';
$assert( str_contains( $maintain_docs_workflow, $recipe_recent_fragment ), 'The recipe must record runner.recentSourceChanges.' );
$assert( str_contains( $maintain_docs_workflow, '--argjson recentSourceChanges "$recent_source_changes"' ), 'The recipe builder must receive the recent source changes list.' );
$assert( str_contains( $maintain_docs_workflow, '--argjson recentSourceChangesSince "$recent_source_changes_since"' ), 'The recipe builder must receive the recent source changes window.' );
$assert( str_contains( $maintain_docs_workflow, '--argjson recentSourceChangesFiltered "$recent_source_changes_filtered"' ), 'The recipe builder must receive the filtered commit count.' );
$assert( str_contains( $maintain_docs_workflow, "non-user-facing commit(s) filtered" ) && str_contains( $maintain_docs_workflow, '"$recent_source_changes_filtered"' ), 'The prepare log line must include the filtered commit count.' );
$recent_recipe_filter = '($recent | fromjson) as $recentSourceChanges | ($recentSince | fromjson) as $recentSourceChangesSince | ($recentFiltered | fromjson) as $recentSourceChangesFiltered | false as $successRequiresPr | {' . $recipe_recent_fragment;
$input_since   = array( 'date' => '2026-11-05T12:00:00Z', 'basis' => 'input' );
$recipe_runner = $run_jq( $recent_recipe_filter, null, array( 'recent' => json_encode( $merged_records ), 'recentSince' => json_encode( $input_since ), 'recentFiltered' => '8' ) );
$assert( $merged_records === ( $recipe_runner['recentSourceChanges'] ?? null ), 'runner.recentSourceChanges must carry sha, date, and subject records.' );
$assert( $input_since === ( $recipe_runner['recentSourceChangesSince'] ?? null ), 'runner.recentSourceChangesSince must record the window date and basis.' );
$assert( 8 === ( $recipe_runner['recentSourceChangesFiltered'] ?? null ), 'runner.recentSourceChangesFiltered must record the number of dropped commits.' );
$no_brief_runner = $run_jq( $recent_recipe_filter, null, array( 'recent' => 'null', 'recentSince' => 'null', 'recentFiltered' => 'null' ) );
$assert( ! array_key_exists( 'recentSourceChanges', $no_brief_runner ) && ! array_key_exists( 'recentSourceChangesSince', $no_brief_runner ) && ! array_key_exists( 'recentSourceChangesFiltered', $no_brief_runner ), 'Runs without a brief must omit runner.recentSourceChanges, runner.recentSourceChangesSince, and runner.recentSourceChangesFiltered.' );
$example_recent = $example['runner']['recentSourceChanges'] ?? null;
$assert( is_array( $example_recent ) && array() !== $example_recent, 'The maintenance recipe example must show runner.recentSourceChanges.' );
foreach ( $example_recent as $example_change ) {
	$assert( array( 'sha', 'date', 'subject' ) === array_keys( $example_change ), 'runner.recentSourceChanges entries must contain exactly sha, date, and subject.' );
}
$assert( is_int( $example['runner']['recentSourceChangesFiltered'] ?? null ), 'The maintenance recipe example must show runner.recentSourceChangesFiltered.' );
$example_since = $example['runner']['recentSourceChangesSince'] ?? null;
$assert( is_array( $example_since ) && array( 'date', 'basis' ) === array_keys( $example_since ) && in_array( $example_since['basis'], array( 'docs_last_changed', 'fallback_30_days', 'input' ), true ), 'The maintenance recipe example must show runner.recentSourceChangesSince with date and basis.' );
$assert( str_contains( (string) file_get_contents( $root . '/README.md' ), '| `recent_changes_since` | empty |' ), 'README inputs table must document recent_changes_since.' );

/*
 * Source delta status (docs-agent#209). Each case runs the workflow's own jq
 * filters: validation accepts an optional status (live default, pending,
 * withdrawn) and string status_reason, and partitioning sends only live entries
 * to the agent, lists pending entries as "Waiting to ship", and counts all three.
 * A maintenance delta with no live entries records a skipped run.
 */
$status_validate_filter  = $workflow_filter( 'source_delta_validate_filter' );
$status_partition_filter = $workflow_filter( 'source_delta_partition_filter' );
$waiting_items_filter    = $workflow_filter( 'waiting_to_ship_items_filter' );
$jq_accepts              = static function ( string $filter, array $input ): bool {
	$process = proc_open( 'jq -c ' . escapeshellarg( $filter ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	fwrite( $pipes[0], (string) json_encode( $input, JSON_THROW_ON_ERROR ) );
	fclose( $pipes[0] );
	stream_get_contents( $pipes[1] );
	stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	return 0 === proc_close( $process );
};
$delta_entry = static fn( string $id, array $extra = array() ): array => array_merge( array( 'id' => $id, 'source_refs' => array( "src/{$id}.php" ), 'requires_documentation_change' => false ), $extra );
$status_cases = array(
	'legacy entries without status are live' => array(
		'delta'    => array( $delta_entry( 'a' ), $delta_entry( 'b', array( 'requires_documentation_change' => true ) ) ),
		'live'     => array( 'a', 'b' ),
		'counts'   => array( 'live' => 2, 'pending' => 0, 'withdrawn' => 0 ),
		'waiting'  => '',
	),
	'explicit live, pending with reason, withdrawn' => array(
		'delta'    => array( $delta_entry( 'shipped', array( 'status' => 'live' ) ), $delta_entry( 'flagged', array( 'status' => 'pending', 'status_reason' => 'Behind the new-editor feature flag.', 'requires_documentation_change' => true ) ), $delta_entry( 'reverted', array( 'status' => 'withdrawn', 'status_reason' => 'Reverted in #42.' ) ) ),
		'live'     => array( 'shipped' ),
		'counts'   => array( 'live' => 1, 'pending' => 1, 'withdrawn' => 1 ),
		'waiting'  => '- `flagged`: Behind the new-editor feature flag.',
	),
	'only pending and withdrawn is a skipped run' => array(
		'delta'    => array( $delta_entry( 'train', array( 'status' => 'pending' ) ), $delta_entry( 'deploy', array( 'status' => 'pending', 'status_reason' => 'Waiting for the Thursday deploy.' ) ), $delta_entry( 'gone', array( 'status' => 'withdrawn' ) ) ),
		'live'     => array(),
		'counts'   => array( 'live' => 0, 'pending' => 2, 'withdrawn' => 1 ),
		'waiting'  => "- `train`\n- `deploy`: Waiting for the Thursday deploy.",
	),
	'unknown status is rejected' => array( 'delta' => array( $delta_entry( 'a', array( 'status' => 'shipped' ) ) ), 'reject' => true ),
	'null status is rejected' => array( 'delta' => array( $delta_entry( 'a', array( 'status' => null ) ) ), 'reject' => true ),
	'non-string status_reason is rejected' => array( 'delta' => array( $delta_entry( 'a', array( 'status' => 'pending', 'status_reason' => 7 ) ) ), 'reject' => true ),
	'duplicate ids across statuses are rejected' => array( 'delta' => array( $delta_entry( 'a' ), $delta_entry( 'a', array( 'status' => 'pending' ) ) ), 'reject' => true ),
);
foreach ( $status_cases as $case_name => $case ) {
	if ( ! empty( $case['reject'] ) ) {
		$assert( ! $jq_accepts( $status_validate_filter, $case['delta'] ), "source_delta status case '{$case_name}' must fail validation." );
		continue;
	}
	$validated = $run_jq( $status_validate_filter, $case['delta'] );
	$assert( $case['delta'] === $validated, "source_delta status case '{$case_name}' must pass validation unchanged." );
	$partition = $run_jq( $status_partition_filter, $validated );
	$assert( $case['live'] === array_column( $partition['live'], 'id' ), "source_delta status case '{$case_name}' must send only live entries to the agent." );
	$assert( $case['counts'] === $partition['counts'], "source_delta status case '{$case_name}' must count entries by status." );
	$assert( $case['waiting'] === $run_jq( $waiting_items_filter, $partition['pending'] ), "source_delta status case '{$case_name}' must list pending entries with their reasons as Waiting to ship." );
	$assert( array() === array_filter( $partition['pending'], static fn( array $entry ): bool => in_array( $entry['id'], $case['live'], true ) ), "source_delta status case '{$case_name}' must keep pending entries out of the live delta." );
}
foreach ( array(
	'source_delta_input="$(printf \'%s\' "$INPUT_SOURCE_DELTA" | jq -c "$source_delta_validate_filter")"' => 'prepare must validate the caller source_delta with the status-aware filter.',
	'source_delta="$(printf \'%s\' "$source_delta_partition" | jq -c \'.live\')"' => 'Only live entries may become the agent, recipe, brief, and completion-validator delta.',
	'has_live_source_delta=false' => 'A maintenance delta with no live entries must be detected.',
	"run_agent: \${{ inputs.run_agent && needs.prepare.outputs.has_live_source_delta == 'true' }}" => 'A maintenance delta with no live entries must record a skipped run the same way run_agent: false does.',
	'completion_prompt="$completion_prompt"$\'\n\n\'"Waiting to ship:' => 'Pending entries must be listed as Waiting to ship in the prompt.',
	'"\n### Waiting to ship\n\n' => 'Pending entries must be listed as Waiting to ship in the pull request body.',
	'sourceDelta:$sourceDelta,sourceDeltaPending:$sourceDeltaPending,sourceDeltaStatusCounts:$sourceDeltaStatusCounts' => 'The recipe must record pending entries and counts by status.',
	'value: ${{ jobs.prepare.outputs.source_delta_status_counts }}' => 'maintain-docs.yml must expose counts by status as a workflow output.',
) as $status_fragment => $status_message ) {
	$assert( str_contains( $maintain_docs_workflow, $status_fragment ), $status_message );
}

/*
 * Source repositories (docs-agent#210): source_repositories adds read-only
 * repositories to the recent source changes brief. Hosts normalize to https URLs,
 * each host uses its own API base and optional SOURCE_READ_TOKENS entry, every
 * line is labeled with its repository, and source tokens stay in prepare.
 */
$source_fixture  = $read_json( $root . '/tests/source-repositories.fixture.json' );
$source_filter   = $workflow_filter( 'source_repositories_filter' );
$tokens_filter   = $workflow_filter( 'source_read_tokens_filter' );
$api_filter      = $workflow_filter( 'recent_source_api_filter' );
$jq_rejects      = static function ( string $filter, $input, array $args = array() ): bool {
	$command = 'jq -c';
	foreach ( $args as $arg_name => $arg_value ) {
		$command .= ' --arg ' . escapeshellarg( (string) $arg_name ) . ' ' . escapeshellarg( (string) $arg_value );
	}
	$process = proc_open( $command . ' ' . escapeshellarg( $filter ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	fwrite( $pipes[0], (string) json_encode( $input ) );
	fclose( $pipes[0] );
	stream_get_contents( $pipes[1] );
	stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	return 0 !== proc_close( $process );
};
$server_args = array( 'server' => $source_fixture['server'] );
$assert( $source_fixture['expected'] === $run_jq( $source_filter, $source_fixture['input'], $server_args ), 'source_repositories must normalize host (default github.server_url), ref, paths, and the repository label.' );
$assert( array() === $run_jq( $source_filter, array(), $server_args ), 'The default empty source_repositories must stay an empty list.' );
foreach ( $source_fixture['invalid'] as $invalid_index => $invalid_sources ) {
	$assert( $jq_rejects( $source_filter, $invalid_sources, $server_args ), "Malformed source_repositories fixture #{$invalid_index} must be rejected." );
}
$assert( $source_fixture['tokens']['expected'] === $run_jq( $tokens_filter, $source_fixture['tokens']['input'] ), 'SOURCE_READ_TOKENS keys must normalize to https host URLs.' );
foreach ( $source_fixture['tokens']['invalid'] as $invalid_index => $invalid_tokens ) {
	$assert( $jq_rejects( $tokens_filter, $invalid_tokens ), "Malformed SOURCE_READ_TOKENS fixture #{$invalid_index} must be rejected." );
}
foreach ( $source_fixture['api_bases'] as $source_host => $expected_api ) {
	$assert( $expected_api === $run_jq( $api_filter, (string) $source_host ), "Source host {$source_host} must use API base {$expected_api}." );
}
$labeled_records = $run_jq( $merge_filter, $source_fixture['labeled_records'], array( 'since' => '', 'cap' => '40' ) )['changes'];
$assert( 3 === count( $labeled_records ), 'The brief must dedupe commits per repository, keeping equal SHAs from different repositories.' );
$assert( $source_fixture['expected_labeled_prompt'] === $run_jq( $render_filter, $labeled_records, $docs_basis_args ), 'Each brief line from a source repository must carry its repository label.' );
$assert( str_contains( $maintain_docs_workflow, 'INPUT_SOURCE_REPOSITORIES: ${{ inputs.source_repositories }}' ) && 1 === preg_match( '/^      source_repositories:\n(?:        .*\n)*?        default: "\[\]"$/m', $maintain_docs_workflow ), 'source_repositories must be an optional input that defaults to [] and reaches prepare.' );
$assert( 1 === preg_match( '/      SOURCE_READ_TOKENS:\n(?:        .*\n)*?        required: false/m', $maintain_docs_workflow ), 'SOURCE_READ_TOKENS must be an optional reusable-workflow secret.' );
$assert( 1 === substr_count( $maintain_docs_workflow, 'secrets.SOURCE_READ_TOKENS' ) && strpos( $maintain_docs_workflow, 'secrets.SOURCE_READ_TOKENS' ) < strpos( $maintain_docs_workflow, '  run-agent:' ), 'SOURCE_READ_TOKENS must reach only the prepare step, never the agent or publication job.' );
$assert( str_contains( $maintain_docs_workflow, 'completion_prompt="$completion_prompt"$\'\n\n\'"$source_repositories_prompt"' ), 'Source repositories must be named by owner/repo in the completion prompt.' );
$assert( str_contains( (string) file_get_contents( $root . '/README.md' ), '| `source_repositories` | `[]` |' ), 'README inputs table must document source_repositories.' );

$workflow_readme = (string) file_get_contents( $root . '/.github/workflows/README.md' );
foreach ( array( 'Docs Agent Runner Recipe', 'portable recipe', 'Docs Agent owns the native package' ) as $migration_note_text ) {
	$assert( str_contains( $workflow_readme, $migration_note_text ), "Workflow README missing agent runtime note: {$migration_note_text}" );
}
$assert( str_contains( $workflow_readme, 'v0.65.0' ), 'Workflow README must record the WP Codebox release tag.' );
$assert( str_contains( $maintain_docs_workflow, 'product_site: ${{ inputs.product_site }}' ), 'maintain-docs.yml must forward product_site unchanged to WP Codebox.' );
$assert( str_contains( (string) file_get_contents( $root . '/README.md' ), '| `product_site` | empty |' ), 'README inputs table must document product_site.' );
$assert( str_contains( $workflow_readme, 'Diagnostic messages that name runtime classes remain reviewable' ), 'Workflow README must document diagnostic-versus-source detection.' );
$assert( str_contains( $workflow_readme, 'allowlisted review artifacts' ), 'Workflow README must document the WP Codebox upload allowlist.' );
$assert( str_contains( $workflow_readme, 'normalized failed result' ), 'Workflow README must document normalized WP Codebox failures.' );
$assert( str_contains( $workflow_readme, 'sanitizes private runtime paths' ), 'Workflow README must document private runtime-path sanitization.' );
$assert( str_contains( $workflow_readme, 'https://github.com/Automattic/wp-codebox/issues/1767' ), 'Workflow README must link the WP Codebox runtime closure issue.' );
$assert( str_contains( $workflow_readme, 'Docs Agent declares the runtime sources' ), 'Workflow README must document Docs Agent ownership of the runtime closure.' );
$assert( str_contains( $workflow_readme, 'WP Codebox materializes and lowers them under its generic runtime contract' ), 'Workflow README must document the generic producer lowering boundary.' );
$assert( str_contains( $workflow_readme, 'compact reviewer transcript' ), 'Workflow README must document the compact reviewer transcript upload.' );
$assert( str_contains( $workflow_readme, 'private paths' ), 'Workflow README must document the reviewer transcript privacy boundary.' );
$assert( str_contains( $workflow_readme, 'pre-sanitization reviewer-evidence descriptor' ), 'Workflow README must document the pre-sanitization reviewer-evidence descriptor.' );
$assert( str_contains( $workflow_readme, 'reviewer-safe workflow-result projection' ), 'Workflow README must document the reviewer-safe workflow-result projection.' );
$assert( str_contains( $workflow_readme, 'pre-redaction trusted apply input' ), 'Workflow README must document the pre-redaction trusted apply input.' );
$assert( str_contains( $workflow_readme, 'wp-codebox/runner-workspace-apply-outcome/v1' ) && str_contains( $workflow_readme, 'writes-not-applied' ), 'Workflow README must document the WP Codebox runner-workspace apply outcome.' );
$assert( str_contains( $workflow_readme, 'independent of the reusable-workflow revision' ), 'Workflow README must distinguish package and reusable-workflow revisions.' );

$declared_artifact_names = array_keys( $expected_artifact_schemas );
foreach ( $declared_artifact_names as $artifact_name ) {
	$assert( str_contains( $maintain_docs_workflow, $artifact_name ), "maintain-docs.yml missing typed artifact declaration {$artifact_name}." );
}

$example_text = (string) file_get_contents( $example_path );
foreach ( array( '/path/to', '/Users/', 'localhost', '127.0.0.1' ) as $local_path_fragment ) {
	$assert( ! str_contains( $example_text, $local_path_fragment ), "Example runner config must not contain local-only path or host fragment: {$local_path_fragment}" );
}
$example_artifacts = $example['artifacts']['expected'] ?? null;
$assert( is_array( $example_artifacts ), 'Example runner config must include expected artifact names.' );
$example_declarations = $example['artifacts']['declarations'] ?? null;
$assert( is_array( $example_declarations ), 'Example runner config must include typed artifact declarations.' );
$example_artifacts_by_name = array();
foreach ( $example_declarations as $artifact ) {
	$assert( is_array( $artifact ), 'Example runner config typed artifact entries must be objects.' );
	$example_artifacts_by_name[ (string) ( $artifact['name'] ?? '' ) ] = $artifact;
}
foreach ( $expected_artifact_schemas as $name => $schema ) {
	$assert( in_array( $name, $example_artifacts, true ), "Example runner config expected_artifacts missing {$name}." );
	$assert( isset( $example_artifacts_by_name[ $name ] ), "Example runner config missing typed artifact {$name}." );
	$assert( 'docs-agent/artifact-declaration/v1' === ( $example_artifacts_by_name[ $name ]['schema'] ?? '' ), "Example runner config typed artifact {$name} declaration schema mismatch." );
	$assert( $schema === ( $example_artifacts_by_name[ $name ]['artifact_schema'] ?? '' ), "Example runner config typed artifact {$name} schema mismatch." );
}
$completion_declaration = $example_artifacts_by_name['docs_agent_completion_report'];
$assert( false === ( $completion_declaration['required'] ?? null ), 'The runtime completion artifact declaration must remain optional until post-command validation runs.' );
$example_source_delta = $example['runner']['sourceDelta'] ?? array();
$assert( is_array( $example_source_delta ) && array() !== $example_source_delta && array() !== ( $example_source_delta[0]['source_refs'] ?? array() ), 'The maintenance recipe example must use a non-empty caller-bounded source delta.' );
$example_completion_checks = array_values( array_filter( $example['runner']['driftChecks'] ?? array(), static fn( $check ): bool => isset( $check['artifact']['name'] ) && 'docs_agent_completion_report' === $check['artifact']['name'] ) );
$assert( 1 === count( $example_completion_checks ), 'The recipe example must declare exactly one completion command artifact.' );
$assert( array( 'name' => 'docs_agent_completion_report', 'type' => 'DocsAgentCompletionReport', 'path' => 'docs-agent-completion-report.json' ) === $example_completion_checks[0]['artifact'], 'The example completion command artifact must use the generic name/type/path shape.' );

/*
 * Native Agents API package validation.
 *
 * The native packages are flat agent specs that import through the Agents API
 * runtime bundle importer (`wp_agent_import_runtime_bundles`), which requires
 * `agent.{agent_slug, agent_name, agent_config, meta}`. Each package is the sole
 * instruction authority for its lane and preserves a workspace-only editing
 * boundary with no agent-owned git/PR publication.
 */
$native_spec = $read_json( $root . '/tests/native-agent.validate-package-spec.json' );
$native_dirs = array();
foreach ( $native_spec['native_package_dirs'] ?? array() as $package_name => $native_package_dir ) {
	$native_dir = realpath( $root . '/tests/' . $native_package_dir );
	$assert( is_string( $native_dir ) && is_dir( $native_dir ), "Native package dir must point to an existing directory for {$package_name}." );
	$native_dirs[ $package_name ] = $native_dir;
}

$expected_native_paths = array();
foreach ( $native_spec['agents'] ?? array() as $native_file => $native_assertions ) {
	$expected_native_paths[] = $native_dirs[ $native_assertions['package'] ] . '/' . $native_file;
}
sort( $expected_native_paths );
$actual_native_paths = glob( $root . '/bundles/*/native/*.agent.json' ) ?: array();
sort( $actual_native_paths );
$assert( $expected_native_paths === $actual_native_paths, 'Docs Agent must expose exactly the five declared native packages.' );

foreach ( $native_spec['agents'] ?? array() as $native_file => $native_assertions ) {
	$native_package_name = $native_assertions['package'] ?? '';
	$native_dir          = $native_dirs[ $native_package_name ] ?? null;
	$assert( is_string( $native_dir ), "Native package {$native_file} must name an existing native package directory." );
	$native_path = $native_dir . '/' . $native_file;
	$assert( is_file( $native_path ), "Missing native agent package file: {$native_file}" );

	$native_package = $read_json( $native_path );

	$agent = $native_package['agent'] ?? array();
	$assert( is_array( $agent ), "Native package {$native_file} must declare an agent object." );
	$source_revision = (string) ( $native_assertions['source_revision'] ?? '' );
	$assert( '' !== $source_revision, "Native package {$native_file} must declare its immutable source revision in the test spec." );
	$assert( "Automattic/docs-agent@{$source_revision}" === ( $native_package['source_ref'] ?? '' ), "Native package {$native_file} source_ref must resolve to the commit that contains this package." );
	$assert( $source_revision === ( $native_package['source_revision'] ?? '' ), "Native package {$native_file} source_revision must identify the commit that contains this package." );
	$assert( $source_revision === ( $agent['meta']['source_version'] ?? '' ), "Native package {$native_file} imported source_version must identify the package commit." );

	// agents-api importer required shape.
	$assert( ( $native_assertions['agent_slug'] ?? '' ) === ( $agent['agent_slug'] ?? '' ), "Native package {$native_file} agent_slug mismatch." );
	$assert( is_string( $agent['agent_name'] ?? null ) && '' !== trim( (string) $agent['agent_name'] ), "Native package {$native_file} must declare a non-empty agent_name." );
	$assert( is_array( $agent['agent_config'] ?? null ), "Native package {$native_file} must declare an agent_config object." );
	$assert( is_array( $agent['meta'] ?? null ), "Native package {$native_file} must declare a meta object." );

	$config = $agent['agent_config'];
	$assert( is_string( $config['instructions'] ?? null ) && '' !== trim( (string) $config['instructions'] ), "Native package {$native_file} agent_config.instructions must be a non-empty string." );
	$tools = $config['enabled_tools'] ?? array();
	$assert( is_array( $tools ) && array() !== $tools, "Native package {$native_file} agent_config.enabled_tools must be a non-empty list." );

	foreach ( $native_assertions['required_tools'] ?? array() as $required_tool ) {
		$assert( in_array( $required_tool, $tools, true ), "Native package {$native_file} missing required tool: {$required_tool}" );
	}

	$workspace_tools = array_values(
		array_filter(
			$tools,
			static fn( $tool ): bool => is_string( $tool ) && str_starts_with( $tool, 'workspace_' )
		)
	);
	$assert( ( $native_assertions['permitted_workspace_tools'] ?? array() ) === $workspace_tools, "Native package {$native_file} workspace tools do not match its permitted workspace tool policy." );

	$required_tool_call_rule = $native_assertions['required_tool_call_rule'] ?? null;
	if ( is_array( $required_tool_call_rule ) ) {
		$assert( in_array( $required_tool_call_rule, $config['tool_call_rules'] ?? array(), true ), "Native package {$native_file} must enforce its required tool-call rule." );
	} else {
		$assert( array() === ( $config['tool_call_rules'] ?? null ), "Native package {$native_file} must allow evidence-backed no-change completion without a no-op write." );
	}

	// Bounded discovery keeps a write-required lane from spending its whole
	// turn budget reading: discovery is capped before the first write and
	// between writes, so documentation lands incrementally.
	foreach ( $native_assertions['required_bounded_discovery_rules'] ?? array() as $bounded_rule ) {
		$assert( in_array( $bounded_rule, $config['tool_call_rules'] ?? array(), true ), "Native package {$native_file} must enforce bounded discovery rule: " . ( $bounded_rule['id'] ?? '' ) );
		foreach ( array_merge( $bounded_rule['limited_tools'] ?? array(), $bounded_rule['require_one_of'] ?? array(), array( $bounded_rule['after_tool'] ?? '' ) ) as $rule_tool ) {
			$assert( in_array( $rule_tool, $tools, true ), "Native package {$native_file} bounded discovery rule references a tool it does not enable: {$rule_tool}" );
		}
		$assert( array() === array_intersect( $bounded_rule['limited_tools'] ?? array(), $bounded_rule['require_one_of'] ?? array() ), "Native package {$native_file} bounded discovery must not limit its own commit tools." );
	}
	if ( isset( $native_assertions['required_bounded_discovery_rules'] ) ) {
		$assert( count( $native_assertions['required_bounded_discovery_rules'] ) + 1 === count( $config['tool_call_rules'] ?? array() ), "Native package {$native_file} must declare only its write gate and bounded discovery rules." );
	}

	// Runner-neutral boundary: no agent-owned publication tools.
	foreach ( $native_spec['forbidden_publication_tools'] ?? array() as $forbidden_tool ) {
		$assert( ! in_array( $forbidden_tool, $tools, true ), "Native package {$native_file} must not enable publication tool: {$forbidden_tool}" );
	}

	$instructions = strtolower( (string) $config['instructions'] );
	foreach ( $native_assertions['instructions_must_contain'] ?? array() as $required_phrase ) {
		$assert( str_contains( $instructions, strtolower( (string) $required_phrase ) ), "Native package {$native_file} instructions missing required text: {$required_phrase}" );
	}
	foreach ( $native_assertions['instructions_must_not_contain'] ?? array() as $forbidden_phrase ) {
		$assert( ! str_contains( $instructions, strtolower( (string) $forbidden_phrase ) ), "Native package {$native_file} instructions contain forbidden text: {$forbidden_phrase}" );
	}

	// Maintenance must not strip accurate content (docs-agent#190): it keeps
	// accurate text and concrete source-backed values, edits only what source
	// contradicts or lacks, and deletes a section only when the feature is gone.
	if ( ! empty( $native_assertions['requires_content_preservation'] ) ) {
		$preservation_phrases = $native_spec['content_preservation_phrases'] ?? array();
		$assert( is_array( $preservation_phrases ) && count( $preservation_phrases ) >= 5, 'The package spec must declare the content-preservation phrases.' );
		foreach ( $preservation_phrases as $preservation_phrase ) {
			$assert( str_contains( $instructions, strtolower( (string) $preservation_phrase ) ), "Native package {$native_file} must carry the content-preservation rule: {$preservation_phrase}" );
		}
	}
}

foreach ( array( 'technical-docs-maintenance-agent.agent.json', 'user-docs-maintenance-agent.agent.json' ) as $maintenance_package ) {
	$assert( ! empty( $native_spec['agents'][ $maintenance_package ]['requires_content_preservation'] ), "Maintenance package {$maintenance_package} must be validated for content preservation." );
}

fwrite( STDOUT, "Docs Agent native package validation passed.\n" );
