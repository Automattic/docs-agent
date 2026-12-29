# Docs Agent

Automated documentation and skills upkeep for GitHub repositories.

Docs Agent helps repositories keep source-grounded maintenance surfaces current. A consumer repository adds one reusable GitHub Actions workflow, chooses the lane, points Docs Agent at the paths it may edit, and gets either a clean no-op run or one reusable pull request.

## What It Maintains

- **Technical docs**: developer, site-owner, operator, contributor, and integrator documentation.
- **User docs**: non-technical product documentation for frontend users.
- **Skills**: live agent skill instructions and generated packaged skill outputs.

Docs Agent is designed for living docs and live instruction upkeep, not shallow generated summaries. The technical docs lane can explain skills for humans; the skills lane maintains executable skill instructions themselves.

## Quick Start

Create `.github/workflows/docs-agent.yml` in the repository whose docs should be maintained:

```yaml
name: Docs Agent

on:
  workflow_dispatch:
  schedule:
    - cron: '17 6 * * *'

permissions:
  contents: write
  pull-requests: write
  issues: write

jobs:
  docs-agent:
    uses: Automattic/docs-agent/.github/workflows/maintain-docs.yml@main
    with:
      audience: technical
      base_ref: trunk
      docs_branch: docs-agent/my-repo-docs
      writable_paths: README.md,docs/**
      source_delta: '[{"id":"scheduled-source-window","source_refs":["src/**","tests/**"],"requires_documentation_change":false}]'
    secrets:
      OPENAI_API_KEY: ${{ secrets.OPENAI_API_KEY }}
      EXTERNAL_PACKAGE_SOURCE_POLICY: ${{ secrets.DOCS_AGENT_EXTERNAL_PACKAGE_SOURCE_POLICY }}
```

Docs Agent targets the calling repository and forwards its scoped `${{ github.token }}` to WP Codebox for checkout and publication. The consumer must grant `contents: write`, `pull-requests: write`, and `issues: write`; no `ACCESS_TOKEN` secret is required for this same-repository contract. `OPENAI_API_KEY` is optional in the reusable workflow schema but required for a live `run_agent: true` OpenAI run. `EXTERNAL_PACKAGE_SOURCE_POLICY` is a separate required secret: WP Codebox uses it to authorize the selected Docs Agent package and the complete WordPress-native runtime closure. Replace the prior v1 secret value with the exact value below; its secret name and workflow mapping are unchanged.

To give docs pull requests CI, publish them as a GitHub App. GitHub does not start `pull_request` workflows for pull requests opened with `github.token`. Pass the app's ID and private key as `PUBLISH_APP_ID` and `PUBLISH_APP_PRIVATE_KEY`. WP Codebox mints an installation token for the calling repository inside the agent job, so the pull request opens as that app and triggers the repository's `pull_request` workflows. Install the app on the calling repository with `contents`, `pull-requests`, and `issues` write. Installation tokens last one hour, which covers the default 30-minute time budget. A token minted in an earlier caller job does not work, because GitHub drops job outputs that contain secrets, so pass the credentials instead.

`PUBLISH_TOKEN` is an optional explicit override, for example a fine-grained personal access token from a machine account limited to the calling repository. It takes precedence over the app credentials. When neither is set, WP Codebox falls back to `${{ github.token }}` as above, and those docs pull requests get no CI.

```yaml
    secrets:
      PUBLISH_APP_ID: ${{ secrets.MY_APP_ID }}
      PUBLISH_APP_PRIVATE_KEY: ${{ secrets.MY_APP_PRIVATE_KEY }}
```

Configure `DOCS_AGENT_EXTERNAL_PACKAGE_SOURCE_POLICY` with this exact v1 JSON value:

```json
{"version":1,"repositories":{"automattic/docs-agent":["bundles/technical-docs-agent/native/technical-docs-bootstrap-agent.agent.json","bundles/technical-docs-agent/native/technical-docs-maintenance-agent.agent.json","bundles/user-docs-agent/native/user-docs-bootstrap-agent.agent.json","bundles/user-docs-agent/native/user-docs-maintenance-agent.agent.json","bundles/skills-agent/native/skills-maintenance-agent.agent.json"]},"runtime_sources":{"automattic/agents-api":["."],"wordpress/php-ai-client":["."]},"runtime_artifacts":[{"url":"https://downloads.wordpress.org/plugin/ai-provider-for-openai.1.0.3.zip","sha256":"48f3c0c714b3164cda79d320829830d5a0ea1116e0b19653da8af898a22d3bb6"}]}
```

The policy authorizes five exact public Docs Agent packages, two exact runtime git repository/root pairs, and the checksum-pinned OpenAI provider ZIP. It does not grant target-repository publication access.

For repositories that run their own preflight detection, pass `run_agent: false` when no docs work is needed. The workflow records a deterministic skipped run instead of booting the agent runtime.

```yaml
jobs:
  detect:
    runs-on: ubuntu-latest
    outputs:
      should_run: ${{ steps.detect.outputs.should_run }}
    steps:
      - id: detect
        run: printf 'should_run=true\n' >> "$GITHUB_OUTPUT"

  docs-agent:
    needs: detect
    uses: Automattic/docs-agent/.github/workflows/maintain-docs.yml@main
    with:
      audience: technical
      base_ref: trunk
      docs_branch: docs-agent/my-repo-docs
      writable_paths: README.md,docs/**
      source_delta: '[{"id":"preflight-delta","source_refs":["src/**","tests/**"],"requires_documentation_change":false}]'
      run_agent: ${{ needs.detect.outputs.should_run == 'true' }}
    secrets:
      OPENAI_API_KEY: ${{ secrets.OPENAI_API_KEY }}
      EXTERNAL_PACKAGE_SOURCE_POLICY: ${{ secrets.DOCS_AGENT_EXTERNAL_PACKAGE_SOURCE_POLICY }}
```

## Workflow Inputs

The consumer API is product-level. Consumer repositories configure the documentation lane, target branch, writable paths, executable verification commands, drift checks, and run gating through reusable workflow inputs.

| Input | Default | Description |
| --- | --- | --- |
| `audience` | `technical` | `technical` for developer/operator docs, `user` for non-technical product docs, or `skills` for live skill upkeep. |
| `run_kind` | `maintenance` | `bootstrap` establishes initial documentation and requires publication; `maintenance` permits a no-change result. |
| `require_pr` | `false` | Require a published target-repository PR for success. Bootstrap always requires publication; set this for maintenance acceptance or remediation runs that must prove a real PR was opened. |
| `base_ref` | `main` | Base branch or ref for the maintenance PR. |
| `docs_branch` | `docs-agent/docs-upkeep` | Stable branch reused for the canonical Docs Agent PR, used exactly as given. |
| `docs_scope` | repository name | Conventional-commit scope for the PR title and commit message, such as the component name: `docs(<scope>): <lane> docs <run_kind>`. |
| `writable_paths` | `README.md,docs/**` | Comma-separated allowlist of paths Docs Agent may edit. |
| `context_repositories` | `[]` | JSON array of read-only evidence repositories with `alias`, `repository`, and optional `revision`. They are authorized for native GitHub reads and remain outside the writable workspace. |
| `bootstrap_contract` | `{}` | Positive bootstrap criteria: `required_paths`, `required_globs`, `entry_points`, and `forbidden_phrases`. Bootstrap calls must provide at least one path, glob, or entry point criterion. |
| `source_delta` | `[]` | Caller-bounded deltas with unique `id`, non-empty `source_refs`, `requires_documentation_change`, and optional `status` (`live` default, `pending`, or `withdrawn`) and `status_reason` string. Only `live` entries are documented; see [Pending Source Changes](#pending-source-changes). Maintenance calls must override the empty default with at least one item; bootstrap may use its positive bootstrap contract and inventory mode instead. |
| `verification_commands` | `[]` | JSON array of canonical runner verification commands executed in the target workspace. |
| `drift_checks` | `[]` | JSON array of canonical runner drift checks executed after verification. |
| `prompt` | empty | Optional additional maintenance instruction. |
| `model` | `gpt-5.5` | OpenAI model id for the live run. Defaults to the WP Codebox contract default, so omitting it changes nothing. |
| `run_agent` | `true` | Set `false` to skip after deterministic preflight says docs are current. |
| `dry_run` | `false` | Set `true` to validate the prepared task without starting a live agent run. |
| `max_turns` | `40` | Maximum agent turns. WP Codebox defaults to 12, which a large source tree can use up on reading before any write. |
| `time_budget_ms` | `1800000` | Agent run time budget in milliseconds. |
| `recent_changes_since` | empty | Optional start of the maintenance recent source changes brief: an ISO 8601 date (`2026-11-01`), a UTC datetime (`2026-11-01T00:00:00Z`), or a day count such as `30d`. Use it to backfill features that shipped before the last docs edit; it raises the brief cap from 40 to 80 commits. Any other value fails `prepare`. Empty keeps the docs-last-changed window. |
| `source_repositories` | `[]` | Optional JSON array of read-only source repositories, each `{host?, repo, ref?, paths?}`: `repo` is `owner/name`, `host` an https URL (default `github.server_url`, also accepted without `https://`), `ref` a branch (default: the repository's default branch), and `paths` a list of paths (default: the whole repository). Maintenance runs add their recent commits to the recent source changes brief, and the completion prompt names them by `owner/repo` so the agent can read them with the read-only GitHub tools. They are never writable. Malformed input fails `prepare`. See [Recent Source Changes](#recent-source-changes). |
| `product_site` | empty | Optional JSON read-only product site (`blueprint`, `plugins`, `start_url`, `login_role`; plugin paths relative to the target workspace), forwarded unchanged to WP Codebox. Set it for user-facing docs so the agent can call `product_page_view` to check real screens; empty leaves behavior unchanged. |
| `runner_labels` | `["ubuntu-latest"]` | JSON array string of runner labels. It sets `runs-on` for every Docs Agent job through `fromJSON`. Set it to self-hosted labels on GitHub Enterprise Server, which has no GitHub-hosted runners. See [GitHub Enterprise Server](#github-enterprise-server) for WP Codebox forwarding. |
| `egress_allowlist` | empty | Comma-separated outbound host allowlist for runners that enforce deny-by-default egress. Exported as the job env `SECEX_EGRESS_RULES`. Empty leaves behavior unchanged. |

`verification_commands` and `drift_checks` are executable caller inputs. Docs Agent appends its own completion-contract check as a separate drift entry after them. The target repository remains the only writable PR boundary.

Bootstrap example criteria:

```yaml
run_kind: bootstrap
bootstrap_contract: >-
  {"required_paths":["README.md","docs/architecture.md","docs/setup.md"],"required_globs":[{"pattern":"docs/**/*.md","min":2}],"entry_points":[{"path":"README.md","must_link_to":["docs/architecture.md","docs/setup.md"]}],"forbidden_phrases":["TODO: document this"]}
```

Maintenance source-delta example:

```yaml
run_kind: maintenance
source_delta: >-
  [{"id":"runtime-contract","source_refs":["src/runtime/**","tests/runtime/**"],"requires_documentation_change":false}]
```

### Pending Source Changes

A merged change is not always visible to users yet: it can wait for a deploy, a release train, or a feature flag ([docs-agent#209](https://github.com/Automattic/docs-agent/issues/209)). The caller works out each entry's status in its own preflight job and sets it on the `source_delta` entry, so release logic specific to a product stays out of Docs Agent:

```yaml
source_delta: >-
  [{"id":"checkout-redesign","source_refs":["src/checkout/**"],"requires_documentation_change":true},
   {"id":"new-editor","source_refs":["src/editor/**"],"requires_documentation_change":true,"status":"pending","status_reason":"Behind the new-editor feature flag."},
   {"id":"old-export","source_refs":["src/export/**"],"requires_documentation_change":false,"status":"withdrawn","status_reason":"Reverted in #412."}]
```

- `status` is optional and defaults to `live`. Any value other than `live`, `pending`, or `withdrawn`, or a `status_reason` that is not a string, fails `prepare`.
- Only `live` entries reach the agent's source delta, the recent source changes brief, the completion validator, and `runner.sourceDelta`.
- `pending` entries never cause edits. They are listed with their reasons under "Waiting to ship" in the prompt and the pull request body, and recorded as `runner.sourceDeltaPending`.
- `withdrawn` entries are dropped and only counted.
- Counts by status are recorded as `runner.sourceDeltaStatusCounts` and exposed as the `source_delta_status_counts` workflow output, for example `{"live":1,"pending":1,"withdrawn":1}`.
- A maintenance run with no `live` entries records a deterministic skipped run, the same as `run_agent: false`: WP Codebox returns `job_status: skipped` without booting the agent runtime.

## Review Artifacts

Docs Agent declares the review artifacts it expects the runner to materialize as typed artifacts:

| Artifact | Schema | Purpose |
| --- | --- | --- |
| `docs_agent_transcript` | `docs-agent/transcript/v1` | Machine-readable run transcript. |
| `docs_agent_change_summary` | `docs-agent/change-summary/v1` | Reviewable summary of documentation or skill changes. |
| `docs_agent_verification_report` | `docs-agent/verification-report/v1` | Verification command results for the target workspace. |
| `docs_agent_drift_report` | `docs-agent/drift-report/v1` | Drift-check results for generated docs, skills, or packaged outputs. |
| `docs_agent_completion_report` | `docs-agent/completion-report/v1` | Host-observed completion report generated from caller inputs, Git, and filesystem checks. |
| `docs_agent_workspace_publication` | `docs-agent/workspace-publication/v1` | Canonical branch and pull request links published by the runner workspace. |

`maintain-docs.yml` writes `expected_artifacts` and `artifact_declarations` into a portable Docs Agent recipe and exposes the same declaration objects as `declared_artifacts_json`. The runtime declaration for `docs_agent_completion_report` remains `required: false` because WP Codebox may evaluate runtime-level required artifacts before post-command validation. The final completion drift entry is mandatory and declares `{name,type,path}`; after deterministic host validation, the validator atomically writes canonical JSON to `.codebox/agent-task-artifacts/docs-agent-completion-report.json`, and WP Codebox stages that declared command artifact for reviewers.

The reusable workflow and helper implementation are pinned to WP Codebox `v0.65.0`: `wp_codebox_release_ref: v0.65.0` and `wp_codebox_workflow_ref` both resolve to the tag commit `0b531ef964617185353813327a420a58cc0f5bf0`. This producer revision is independent of the fixed Docs Agent package revision.

WP Codebox v0.33.6 uploads a reviewer-safe workflow-result projection with public control, workspace-apply, and publication fields plus canonical transcript provenance. It excludes raw `runtime_result`, `outputs.engine_data`, model/provider/tool payloads, source content, private paths, secrets, Git-ignored verification artifacts such as pnpm's symlinked `node_modules` tree, and mutable `.codebox` runtime control files. Tracked or otherwise publishable symlinks remain rejected. Integrity failures retain bounded added, modified, and deleted path evidence, and non-Git workspaces retain a bounded filesystem snapshot fallback. Canonical GitHub repository identity is compared case-insensitively while pull-request URL syntax, pull number, target binding, and API resolution remain strict. The canonical `codebox-transcript` remains the bounded tool-observability surface: its pre-sanitization reviewer-evidence descriptor records the trusted artifact-relative path, schema, verified source digest, and size, which the uploader revalidates before producing the `wp-codebox/reviewer-agent-transcript/v1` projection. Since v0.33.6 that projection decodes the runtime output, so it includes tool observability and the content-free sandbox write ledger instead of a stub. Before apply-back, WP Codebox validates that the runner seed and host workspace identities match; rejected patches retain identity, patch, and changed-file evidence for review. The pre-redaction trusted apply input fixed by [WP Codebox #1842](https://github.com/Automattic/wp-codebox/pull/1842) retains machine-applicable patch bytes privately, then removes them before durable artifact sanitization.

The workflow result records the runner-workspace apply outcome as `workspace_apply` (`wp-codebox/runner-workspace-apply-outcome/v1`): applied, rejected, and unapplied paths plus write-tool call counts. Sandbox and host now share one writable-path glob matcher, so `docs/**` and `docs/**/*.md` behave the same on both sides. If the agent made successful write calls but the canonical patch declared no changes, the run fails at `stage: apply` with `writes-not-applied` instead of passing as a no-op. The exception is edits the agent undid: when the sandbox write ledger proves every touched path ended with its original content, the outcome is `no-op` ([WP Codebox #2708](https://github.com/Automattic/wp-codebox/pull/2708)). See [WP Codebox #2588](https://github.com/Automattic/wp-codebox/pull/2588) and [WP Codebox #2567](https://github.com/Automattic/wp-codebox/issues/2567).

Docs Agent owns native package selection, lane, artifact, prompt, and workspace mapping. The completion command downloads its validator from the independent immutable `DOCS_AGENT_COMPLETION_CONTRACT_REVISION`; native package descriptors remain pinned by `DOCS_AGENT_PACKAGE_REVISION`. Execution, credentials, AI provider selection, sandboxing, and publication are runner-owned concerns outside this repository.

Portable recipe fields include `docsAgent`, `runner.contextRepositories`, `runner.bootstrapContract`, `runner.sourceDelta` (live entries only), `runner.sourceDeltaPending`, `runner.sourceDeltaStatusCounts`, `runner.writablePaths`, caller-owned `runner.validationDependencies`, artifacts, verification commands, drift checks, and review output mapping suggestions.

## Strengthened Success Semantics

A live run succeeds only when four independent layers pass:

1. Agents API completes the selected native package through WP Codebox.
2. Docs Agent generates `docs-agent/completion-report/v1` from validated caller inputs, actual host workspace changes, writable paths, and bootstrap filesystem checks.
3. Caller dependency, verification, and drift commands pass.
4. WP Codebox publishes and verifies a pull request when the outcome and caller policy require one.

For `changes`, `changed_paths` exactly equals the Git diff and every path must be writable. `no_changes` requires a clean workspace. If a sandbox write call succeeds but the canonical patch declares no changes, and the write ledger does not prove that every touched file ended unchanged, WP Codebox fails the run at `stage: apply` (`writes-not-applied`) before the completion check. Only runs without successful write calls, or whose edits were all undone, reach `no_changes`.

For every maintenance outcome, `source_delta` must be non-empty and caller-bounded: each item has a unique ID and non-empty source refs, and those records are copied canonically into the report. Caller-known drift marked `requires_documentation_change: true` requires an actual Markdown or MDX diff. Bootstrap uses `inventory` with its required positive bootstrap contract and deterministic substantive filesystem checks. Model final prose is never parsed or used for completion.

### Recent Source Changes

Maintenance runs also tell the agent what shipped ([docs-agent#200](https://github.com/Automattic/docs-agent/issues/200)). The `prepare` job finds the newest commit on `base_ref` that touched a writable path (globs such as `/**` are stripped to the directory), or uses the last 30 days if there is none. It then lists the commits on `base_ref` since that date for each `source_delta` source ref, unions them by SHA, drops commits whose subject starts with a conventional-commit type that has no user-visible effect (`release`, `chore`, `ci`, `build`, `test`, `refactor`, `style`, `docs`, bare or with a scope or `!`, per [docs-agent#204](https://github.com/Automattic/docs-agent/issues/204)), and keeps the newest 40 of the rest. Subjects without a conventional prefix are kept. The recipe records how many commits were dropped as `runner.recentSourceChangesFiltered`, and the `prepare` log line reports the same count. The list is appended to the prompt after the completion contract as dated short-SHA subjects, or as "No source changes since these docs last changed." when it is empty, and is recorded in the recipe as `runner.recentSourceChanges` (`sha`, `date`, `subject`). The job uses `github.token`, so read-only `contents` access is enough. If the GitHub API call fails, the job logs a warning and the run continues without the section or the recipe field. Bootstrap runs are unchanged.

Any docs edit resets that window, so features that shipped before a small docs fix drop out of the brief. Set `recent_changes_since` to backfill them ([docs-agent#202](https://github.com/Automattic/docs-agent/issues/202)): it takes an ISO 8601 date (`2026-11-01`), a UTC datetime (`2026-11-01T00:00:00Z`), or a day count (`30d`), replaces the docs-last-changed date as the window start, and raises the cap to 80 commits. The section heading then names the start date. Any other format fails `prepare` with an error naming the accepted formats. The recipe records the window start and how it was chosen as `runner.recentSourceChangesSince` (`{date, basis}`, where `basis` is `docs_last_changed`, `fallback_30_days`, or `input`).

Set `source_repositories` when the documented behavior ships from repositories other than the caller ([docs-agent#210](https://github.com/Automattic/docs-agent/issues/210)). The calling repository is still read as described above. Each listed repository is then read over the same window and cap, on its `ref` (or its default branch) and under its `paths` (or the whole repository). Requests go to `https://api.github.com` for `https://github.com` and to `<host>/api/v3` for any other host. Each request uses the token for its host from the optional `SOURCE_READ_TOKENS` secret, a JSON map of host to token such as `{"https://github.example.com":"<token>"}`, and is anonymous when the host has no entry. Once any source repository is listed, every brief line carries a `[repository]` label (`owner/repo`, prefixed with the host when it differs from the caller's server), the caller's lines included, and `runner.recentSourceChanges` entries gain a `repository` field. Commits are deduplicated per repository. The completion prompt also lists each source repository by `owner/repo`, ref, paths, and label, so the agent can read it with the existing read-only GitHub tools. Source repositories are not added to the writable allowlist. `SOURCE_READ_TOKENS` is used only by the `prepare` step, its values are masked in logs, and it is never passed to the agent, publication, or any writing step. Malformed `source_repositories` or `SOURCE_READ_TOKENS` JSON fails `prepare`. A source repository API failure degrades like a caller failure: a warning and no brief.

```yaml
with:
  source_repositories: >-
    [{"repo":"Automattic/jetpack","ref":"trunk","paths":["projects/plugins/jetpack/modules"]},{"host":"https://github.example.com","repo":"support/help-center"}]
secrets:
  SOURCE_READ_TOKENS: ${{ secrets.DOCS_SOURCE_READ_TOKENS }}
```

The validator writes canonical report bytes under the excluded `.codebox` artifact root, so honest no-change runs remain clean and do not trigger publication. The command artifact declaration lets WP Codebox expose those deterministic bytes to reviewers; a runtime declaration or private transcript alone never satisfies semantic completion.

## Pull Request Behavior

Docs Agent opens or updates one canonical PR for the configured branch.

- If the selected maintenance surface is current, the run succeeds only with a non-empty caller-bounded source delta and no workspace diff.
- If maintenance is needed, changes are written only under `writable_paths`.
- The PR head is `docs_branch` exactly as given. Earlier WP Codebox releases appended the workload ID with no separator, which produced doubled names such as `docs-agent/extrachill-shop-user-docsdocs-agent-user-maintenance` ([wp-codebox#2591](https://github.com/Automattic/wp-codebox/issues/2591)).
- The PR title and commit message say what the run did: `docs(<scope>): <lane> docs <run_kind>`, for example `docs(extrachill-shop): user docs maintenance`, where `<scope>` is `docs_scope` (default: the repository name). Skills runs use `docs(<scope>): skills <run_kind>`. The body links the workflow run and lists the writable paths and source-delta IDs. WP Codebox appends the list of changed files, and the body asks for human review before merge.
- If the canonical PR is already open and its branch descends from the current base, later runs append to the same branch and PR instead of creating duplicates. If that branch has fallen behind the base, publication fails until the PR is rebased. If the branch exists without an open PR, WP Codebox publishes to a fresh `<branch>-<base-sha-12>` branch.
- `validation_dependencies` is an optional caller-owned reusable-workflow input. It is passed through the portable recipe and runs before verification commands when a live runner execution needs setup.
- `job_status`, `transcript_summary`, `credential_mode`, `success_requires_pr`, `validation_dependencies`, `source_delta_status_counts`, and bounded `projected_outputs_json` are exposed as reusable workflow outputs. A `run_agent: false` call, or a maintenance call whose `source_delta` has no `live` entries, returns `job_status: skipped`; a `dry_run: true` call validates without starting a model run. `OPENAI_API_KEY` is only required for a live OpenAI run and is never included in recipes, workflow outputs, or artifacts. Bootstrap lanes require a published pull request and its projected URL for success. Maintenance lanes allow a bounded no-change result by default; set `require_pr: true` when an acceptance or remediation run must fail without a valid target-repository PR. Runtime typed artifact declarations remain optional, while the completion post-command artifact is mandatory and exposed through WP Codebox declared-artifact staging. Raw engine data is not exposed as a workflow output or uploaded reviewer artifact.

## Quality Bar

Docs Agent should produce changes that help a new reader or agent adopt the project without sacrificing accuracy.

- Start with a clear introduction path for docs: what the project is, core nomenclature, key concepts, and where to begin.
- Preserve source-grounded technical or product depth after the onboarding layer.
- For skills, preserve prompt quality, routing behavior, tool-use policy, writable-path safety, packaging consistency, and focused review of behavior changes.
- Link behavior back to source evidence such as code, tests, configuration, existing docs, issues, or pull requests.
- Keep generated changes focused and reviewable.
- Prefer a no-op result over speculative or unsupported maintenance.

### Maintenance Keeps Accurate Content

Both maintenance packages treat the existing docs as the baseline. A maintenance run:

- keeps accurate content word for word instead of rephrasing it for tone or brevity;
- changes only what source evidence contradicts and adds what is missing;
- deletes a section, list item, or example only when the feature it describes is gone from the source, and leaves unverified claims unchanged;
- keeps concrete, source-supported examples and numbers (prices, percentages, limits, notice periods, worked examples) rather than replacing them with pointers such as "check the tab";
- treats a value read from settings or configuration as not contradicted, so a documented rate stays unless the source shows a different one;
- reviews `workspace_git_diff` before finishing and restores any removal that the source does not justify.

This rule was added after a shop maintenance run removed accurate sections and a worked fee example ([docs-agent#190](https://github.com/Automattic/docs-agent/issues/190)). `tests/validate-docs-agent-packages.php` fails if either maintenance package loses it.

## Lane Guidance

Use `audience: technical` for developer-facing docs:

- Architecture and lifecycle
- APIs, hooks, filters, abilities, commands, and data contracts
- Extension points and integration guidance
- Local development, tests, release workflows, and operations
- Contributor guidance

Use `audience: user` for frontend/product docs:

- Product overview and setup
- Visible settings and common tasks
- Expected outcomes and permissions
- Compatibility, troubleshooting, and FAQs
- User-visible release behavior

Use `audience: skills` for live skill maintenance:

- Prompt instructions, routing behavior, and tool-use policy
- Writable-path guidance and verification expectations
- Generated packaged skill copies and plugin skill outputs
- Current upstream tool, build, package, and verification contracts from runner-provided context aliases

Run separate workflows or branches for separate lanes. Avoid letting docs lanes and the skills lane edit the same surfaces in one pass.

## Writable Scope

Keep the writable scope narrow. It is the main safety boundary for generated changes.

- Technical docs commonly use `README.md,docs/**`.
- User docs commonly use a dedicated namespace such as `docs/user/**`.
- Skills maintenance commonly uses `skills/**,plugins/**/skills/**,plugins/**/README.md`, plus generated MCP or plugin config files only when build scripts intentionally update them.

Run skills upkeep as its own scheduled lane with `verification_commands`, `drift_checks`, a dedicated branch such as `docs-agent/skills-upkeep`, and writable paths such as `skills/**,packages/**/skills/**,packages/**/README.md`.

## Examples

- `examples/consumer-workflow.yml`: scheduled consumer workflow using `maintain-docs.yml` for technical docs.
- `examples/runner-recipe.example.json`: recipe-oriented config for maintainers debugging the portable Docs Agent contract.

## Native Packages

Docs Agent has one canonical architecture: five standalone native Agents API packages selected by the reusable workflow:

- `bundles/technical-docs-agent/native/technical-docs-bootstrap-agent.agent.json`
- `bundles/technical-docs-agent/native/technical-docs-maintenance-agent.agent.json`
- `bundles/user-docs-agent/native/user-docs-bootstrap-agent.agent.json`
- `bundles/user-docs-agent/native/user-docs-maintenance-agent.agent.json`
- `bundles/skills-agent/native/skills-maintenance-agent.agent.json`

These five `.agent.json` files are the complete executable package surface. Each package is the sole executable instruction authority for its lane. The reusable workflow maps `audience` and `run_kind` to exactly one package and its canonical agent slug; it does not select a separate manifest, flow, pipeline, or memory envelope. Every descriptor uses the package-source revision `b1439da22e1d6ec4be4c1bf6a5b20d713fac1306`, independently of the revision that invokes the reusable workflow, and supplies a byte-level `sha256-bytes-v1` digest.

Package updates advance the package-source revision and all five declared digests atomically. The immutable-source validator reads each package blob from that Git revision, recomputes its digest and canonical slug, and rejects a descriptor that does not match those historical bytes.

All five packages support direct import through `wp_agent_import_runtime_bundles()` and retain the source-grounded workspace-only editing boundary. Both bootstrap lanes (technical and user) have an Agents API completion gate that requires a workspace documentation write before they can finish, so a fresh surface cannot complete as prose only. The user bootstrap lane also declares bounded-discovery rules: after `workspace_show` it may make at most 24 read, list, grep, or GitHub calls before its first documentation write, and at most 16 between writes, so pages land incrementally instead of the turn budget being spent on a full read-first inventory. Maintenance and the other no-change-capable lanes intentionally have no required write-tool gate; deterministic report/diff postconditions continue to reject no-op writes while allowing honest no-change maintenance.

### Compatibility Impact

Direct consumers of the removed legacy `manifest.json`, `flows/`, `pipelines/`, or memory envelopes must migrate to the corresponding native `.agent.json` package listed above. Data Machine is not restored. Existing `maintain-docs.yml` consumers keep the same native architecture, but every maintenance caller must now provide a non-empty caller-bounded `source_delta`; each report item must cover that item's source refs with evidence. Bootstrap callers may instead use inventory mode and must provide positive `bootstrap_contract` criteria. `context_repositories` remains additive.

## Workflow Operation

Consumer repositories call `.github/workflows/maintain-docs.yml`. The workflow accepts the product-level inputs above, selects the matching native package, and invokes the native runner contract. The runner publishes or updates the configured Docs Agent pull request when files change.

Maintainers invoke `maintain-docs.yml` from a consumer workflow to run the native reusable workflow contract.

## GitHub Enterprise Server

A repository on GitHub Enterprise Server (GHES) can call Docs Agent from its own Actions ([#207](https://github.com/Automattic/docs-agent/issues/207)). GHES cannot call a reusable workflow that lives on another instance, so the caller needs both workflows on its own instance:

1. Mirror this repository and `Automattic/wp-codebox` onto the GHES instance at pinned commit SHAs. `maintain-docs.yml` calls `Automattic/wp-codebox/.github/workflows/run-agent-task.yml@<sha>` by owner and name, so the WP Codebox mirror must keep the `Automattic/wp-codebox` path, and it must contain the commit that `maintain-docs.yml` pins.
2. Call the mirrored `maintain-docs.yml` at a full commit SHA. GHES instances that enforce SHA pinning fail at startup on tag or branch refs, and every `uses:` in this repository is SHA-pinned for the same reason.
3. Set `runner_labels` to the instance's self-hosted runner labels and `egress_allowlist` to the hosts the run needs.

```yaml
jobs:
  docs-agent:
    uses: <mirror-owner>/docs-agent/.github/workflows/maintain-docs.yml@<full-commit-sha>
    with:
      runner_labels: '["self-hosted","linux"]'
      egress_allowlist: ghes.example.com,github.com,api.github.com,codeload.github.com,objects.githubusercontent.com,raw.githubusercontent.com,api.openai.com,registry.npmjs.org,downloads.wordpress.org,playground.wordpress.net
      # ...the usual audience, source_delta, and secrets
```

A run on a deny-by-default runner needs outbound access to:

- the target GitHub host (the GHES instance, from `github.server_url` and `github.api_url`)
- `github.com`, `api.github.com`, `codeload.github.com`, and `objects.githubusercontent.com`, for the public Docs Agent packages, runtime sources, and WP Codebox release assets
- `raw.githubusercontent.com`, for the pinned Docs Agent completion validator
- the model provider API, such as `api.openai.com`
- `registry.npmjs.org`
- `downloads.wordpress.org`, for the checksum-pinned provider plugin
- `playground.wordpress.net`

All target-repository URLs come from the runner context: the recent source changes brief reads `github.api_url`, and the publication `clone_url` and workflow-run link use `github.server_url`. On github.com both resolve to the same hosts as before, so existing callers that omit the new inputs see no change.

`maintain-docs.yml` forwards `runner_labels` and `egress_allowlist` unchanged to WP Codebox `run-agent-task.yml`, which declares both since v0.43.0. The WP Codebox `run-agent` job therefore runs on the same runner labels and egress allowlist as the `prepare` job. WP Codebox v0.43.0 also pins every `uses:` to a full commit SHA and uploads its task artifacts with `actions/upload-artifact` v3.2.2-node20 on GHES, where v4 is unsupported.

## Optional Docs Claim Check

Call `check-docs-claims.yml` separately from `maintain-docs.yml` to check factual claims in a docs PR. It snapshots the PR diff, then checks it against the PR's base commit. PR text is treated as data; PR code is never checked out or run. Use a checker model at least as strong as the model that wrote the articles.

```yaml
name: Check documentation claims
on:
  pull_request:
    paths:
      - 'help/**'

permissions:
  contents: read
  pull-requests: read

jobs:
  claims:
    uses: Automattic/docs-agent/.github/workflows/check-docs-claims.yml@<full-commit-sha>
    with:
      pr: ${{ github.event.pull_request.number }}
      docs_paths: help/
      product_name: Example Product
    secrets:
      OPENAI_API_KEY: ${{ secrets.OPENAI_API_KEY }}
```

| Input | Meaning |
| --- | --- |
| `pr` | Required positive PR number in the caller repository. |
| `docs_paths` | Required comma-separated repository-relative files or directory prefixes. Only matching changed files are checked. |
| `product_name` | Optional product name for the judging instructions. |
| `model` | OpenAI checker model ID. Defaults to `gpt-6.2-sol`. |
| `facts_path` | Optional repository-relative file of live facts at the base commit. Live facts take precedence over source and the file must be eligible as evidence. |
| `evidence_exclude` | Optional comma-separated repository-relative files or directory prefixes to exclude from evidence. `docs_paths` and files in `docs/` directories are already excluded. |
| `runner_labels` | JSON array string of labels for both jobs. Defaults to `["ubuntu-latest"]`. |

Like `maintain-docs.yml`, the workflow fetches its script from a full Docs Agent commit pin, not from the caller checkout. When updating the script, advance the workflow pin and keep the pinned implementation commit reachable in `Automattic/docs-agent` (including when merging or releasing the change).

The workflow requires the `OPENAI_API_KEY` secret. The example runs live only when GitHub makes that secret available to the caller (for example, it is not available to ordinary `pull_request` runs from forks). On supported GHES runners, call a same-instance mirror at a full SHA and set `runner_labels`. The runner needs Python 3.9+, Git, curl, and access to the instance's API and artifact service, `raw.githubusercontent.com` for the pinned checker, and `api.openai.com`.

| Output | Meaning |
| --- | --- |
| `ok` | String `true` only for a passed check; `false` for a hold, no matching articles, or an unusable result. |
| `title` | Short verdict or failure title. |
| `head_sha` | Checked PR head SHA from the snapshot, or empty if it could not be captured. |

The job summary shows the verdict and the `docs-claim-verdicts-*` artifact contains the full report. A hold is a successful check run with `ok=false`, not permission to merge. **Merge policy belongs to the consumer.** If using the output to make a decision, require `needs.claims.outputs.ok == 'true'` and verify that `head_sha` still matches the current PR head. The checker does not merge, comment, create check runs, or enforce author or deletion policies.

## Review The Output PR

Docs Agent opens a PR only when it changes files. Review it like any other generated change:

- Check that the changed surface matches current behavior.
- Confirm the agent stayed inside the intended writable paths.
- Confirm the PR scope is one coherent maintenance update.
- Confirm the chosen lane is correct for every changed file.
- Edit, close, or merge based on normal repository review standards.

For skills PRs, also confirm the live instructions match current upstream tool behavior, generated package outputs are aligned after build, and verification results such as `pnpm build`, `pnpm verify`, and drift checks are included in the PR.

## Validation

```bash
php tests/validate-docs-agent-packages.php
php tests/validate-docs-agent-completion-contract.php
php tests/validate-external-native-package-sources.php
php tests/repair-docs-links-smoke.php
WP_CODEBOX_DIR=/path/to/wp-codebox php tests/validate-wp-codebox-run-agent-task-contract.php
actionlint .github/workflows/*.yml
git diff --check
```

The native import test uses the maintained Agents API pure-PHP smoke harness; clone `Automattic/agents-api` and run:

```bash
AGENTS_API_DIR=/path/to/agents-api php tests/native-agent-import.php
```

It imports every native package through `wp_agent_import_runtime_bundles()`, verifies registration and no-change-capable tool rules, and invokes the default native chat handler far enough to resolve each registered agent. It intentionally fails when `AGENTS_API_DIR` is unavailable rather than treating an unexecuted importer as a passing test. It does not execute a model turn because the packages intentionally leave provider/model selection to the caller.

The `Docs Agent Tests` GitHub Actions workflow runs on pull requests and pushes. It fetches Docs Agent history so it can run the immutable native package source validator, then runs the structural package validator, docs-link repair smoke test, and native importer integration test against `Automattic/agents-api` at `78e2dd409010f98fa4d26cdd72572117384ab18d`, the merged commit from [Agents API #428](https://github.com/Automattic/agents-api/pull/428).
