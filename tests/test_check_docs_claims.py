"""Offline tests for the claim checker and its reusable workflow boundary."""

import importlib.util
import io
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch
import urllib.request


REPO = Path(__file__).resolve().parents[1]
SCRIPT = REPO / "scripts/check-docs-claims.py"
SPEC = importlib.util.spec_from_file_location("check_docs_claims", SCRIPT)
claims = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(claims)
WORKFLOW = (REPO / ".github/workflows/check-docs-claims.yml").read_text()
SHA = "a" * 40
ARTICLE = "help/setup.md"


def article(patch="@@ -1 +1 @@\n-Old step\n+New step", additions=1, deletions=1):
    return dict(filename=ARTICLE, status="modified", patch=patch, additions=additions, deletions=deletions)


def submission(added="supported", removed="supported", path="src.txt", line=1):
    return {"no_claim_lines": [], "claims": [
        dict(change=change, line=1, claim=f"{change} claim", verdict=verdict, explanation="A reason.",
             evidence=[] if verdict == "unconfirmed" else [dict(path=path, line=line)])
        for change, verdict in (("added", added), ("removed", removed))
    ]}


class ClaimCheckTests(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name) / "base"
        self.root.mkdir()
        (self.root / "src.txt").write_text("The source line.\n\n")
        (self.root / "help").mkdir()
        (self.root / ARTICLE).write_text("The old article.\n")
        self.snapshot = {"sha": SHA, "files": [article()]}

    def run_check(self, verdicts=None, *, call=None, **inputs):
        def fake_call(payload, deadline):
            return {"status": "completed", "output": [{"type": "function_call", "name": "submit_verdicts",
                    "arguments": json.dumps(verdicts), "call_id": "test"}]}
        return claims.report(self.snapshot, self.root, docs_paths="help/", call=call or fake_call, **inputs)

    def test_changed_lines(self):
        item = article("@@ -2,3 +2,4 @@\n Same\n-Old\n+New\n+\n End\n"
                       "@@ -8 +9 @@ heading\n-Last\n+Final\n\\ No newline at end of file", 3, 2)
        self.assertEqual(claims.changed_lines(item), {
            ("removed", 3): "Old", ("added", 3): "New", ("added", 4): "",
            ("removed", 8): "Last", ("added", 9): "Final",
        })
        self.assertIn("unchanged 5: End", claims.numbered_diff(item))
        self.assertEqual(claims.changed_lines(article("@@ -0,0 +1 @@\n+New", 1, 0)), {("added", 1): "New"})

    def test_incomplete_patches_hold(self):
        for item in (article(None), article(additions=2), article("@@ -1,2 +1,2 @@\n-Old\n+New"),
                     article("-Old\n+New")):
            with self.subTest(item=item):
                with self.assertRaises(claims.ClaimError):
                    claims.changed_lines(item)
                self.snapshot["files"] = [item]
                self.assertIn("full text diff", " ".join(self.run_check(submission())["reasons"]))

    def test_tools_refuse_escape_git_and_symlinks(self):
        outside = self.root.parent / "outside.txt"
        outside.write_text("do not read")
        (self.root / "link").symlink_to(outside)
        (self.root / ".git").mkdir()
        (self.root / "metadata").symlink_to(".git", target_is_directory=True)
        for path in ("../outside.txt", str(outside), "link", ".git", "metadata"):
            with self.subTest(path=path):
                self.assertTrue(claims.run_tool(self.root, "read_file", {"path": path, "start": 1}).startswith("error:"))
                self.assertTrue(claims.run_tool(self.root, "search", {"pattern": "anything", "paths": [path]}).startswith("error:"))
        self.assertEqual(claims.tool_list(self.root, "."), "help/\nsrc.txt")

    def test_search_does_not_inherit_secrets(self):
        with patch.dict(os.environ, {"OPENAI_API_KEY": "secret", "GH_TOKEN": "secret"}), \
                patch.object(claims.subprocess, "run", return_value=subprocess.CompletedProcess([], 0, "src.txt:1:line\n")) as run:
            self.assertEqual(claims.tool_search(self.root, "line", []), "src.txt:1:line")
        self.assertEqual(set(run.call_args.kwargs["env"]), {"PATH"})

    def test_bad_and_excluded_citations_hold(self):
        (self.root / "reference").symlink_to(ARTICLE)
        (self.root / "docs").mkdir()
        (self.root / "docs/other.md").write_text("Other docs")
        for path, line, extra, problem in (
            ("missing.txt", 1, "", "no such file"), ("src.txt", 2, "", "empty"),
            ("src.txt", 100, "", "no such line"), ("src.txt", True, "", "must have a path and a line"),
            (ARTICLE, 1, "", "excluded"), ("reference", 1, "", "excluded"),
            ("docs/other.md", 1, "", "excluded"), ("src.txt", 1, "src.txt", "excluded"),
            (ARTICLE, 1, "src.txt", "excluded"),
        ):
            with self.subTest(path=path, line=line, extra=extra):
                report = self.run_check(submission(path=path, line=line), evidence_exclude=extra)
                self.assertFalse(report["ok"])
                self.assertIn(problem, " ".join(report["reasons"]))

    def test_uncovered_lines_hold(self):
        verdicts = submission()
        verdicts["claims"].pop()
        report = self.run_check(verdicts)
        self.assertFalse(report["ok"])
        self.assertIn("changed lines not covered: removed 1", " ".join(report["reasons"]))
        verdicts["no_claim_lines"].append({"change": "removed", "line": 1})
        self.assertTrue(self.run_check(verdicts)["ok"])

    def test_python_decides_hold_or_pass(self):
        for added, removed, ok in (("supported", "supported", True), ("contradicted", "supported", False),
                                   ("supported", "contradicted", False), ("unconfirmed", "supported", False),
                                   ("supported", "unconfirmed", True), ("unconfirmed", "unconfirmed", False)):
            with self.subTest(added=added, removed=removed):
                report = self.run_check(submission(added, removed))
                self.assertIs(report["ok"], ok)
                self.assertEqual(len(report["verdicts"]), 2)
                if removed == "unconfirmed":
                    self.assertEqual(len(report["notes"]), 1)
                    self.assertNotIn(report["notes"][0], report["reasons"])

    def test_stale_crashed_and_missing_results_hold(self):
        self.assertEqual(claims.outcome(self.snapshot, {"sha": "b" * 40}, self.root)["title"], "Stale result")
        for result in (None, {}, {"sha": SHA, "articles": {}}):
            self.assertFalse(claims.outcome(self.snapshot, result, self.root)["ok"])
        with patch.object(claims, "check", side_effect=RuntimeError("not for publication")):
            report = self.run_check()
            self.assertFalse(report["ok"])
            self.assertNotIn("not for publication", str(report))

    def test_no_articles_has_its_own_hold(self):
        self.snapshot["files"][0]["filename"] = "helpful/not-an-article.md"
        report = self.run_check(call=lambda *args: self.fail("should not call the model"))
        self.assertFalse(report["ok"])
        self.assertEqual(report["title"], "No matching articles")

    def test_prompt_uses_only_supplied_product_and_facts(self):
        payloads = []

        def fake_call(payload, deadline):
            payloads.append(payload)
            return {"status": "completed", "output": [{"type": "function_call", "name": "submit_verdicts",
                    "arguments": json.dumps(submission()), "call_id": "test"}]}

        self.assertTrue(self.run_check(call=fake_call)["ok"])
        self.assertTrue(self.run_check(call=fake_call, product_name="Example Product", model="example-model",
                                       facts_path="src.txt")["ok"])
        generic, configured = (payload["instructions"] for payload in payloads)
        self.assertTrue(generic.startswith("You check help articles before they are published."))
        self.assertNotRegex(generic, r"(?i)live fact|facts file|\.md\b")
        for prompt in (generic, configured):
            self.assertNotRegex(prompt, r"(?i)extra chill|extrachill-docs|platform-map")
        self.assertIn("for Example Product", configured)
        self.assertIn("Read src.txt first. A live fact wins over source.", configured)
        self.assertEqual(payloads[1]["model"], "example-model")
        self.assertEqual(payloads[1]["input"][0]["role"], "user")


def workflow_python(step_id):
    block = WORKFLOW.split(f"id: {step_id}\n", 1)[1].split("          python3 -I - <<'PY'\n", 1)[1]
    return "\n".join(line[10:] for line in block.split("\n          PY\n", 1)[0].splitlines())


class WorkflowTests(unittest.TestCase):
    def test_snapshot_fetches_all_pages_and_rejects_an_incomplete_list(self):
        pr = dict(number=7, changed_files=101, head=dict(sha=SHA), base=dict(sha="b" * 40))
        files = [dict(filename=f"help/{i}.md", patch="@@ -0,0 +1 @@\n+New") for i in range(101)]
        for second_page in (files[100:], []):
            with self.subTest(complete=bool(second_page)), tempfile.TemporaryDirectory() as directory:
                root = Path(directory)
                env = dict(INPUT_PR="7", API_URL="https://github.example/api/v3", REPOSITORY="org/repo",
                           PR_READ_TOKEN="fake", RUNNER_TEMP=directory, GITHUB_OUTPUT=str(root / "output"))
                responses = [io.StringIO(json.dumps(data)) for data in (pr, files[:100], second_page, pr)]
                with patch.dict(os.environ, env), patch.object(urllib.request, "urlopen", side_effect=responses) as get:
                    if second_page:
                        exec(workflow_python("fetch"), {})
                    else:
                        with self.assertRaisesRegex(SystemExit, "complete PR file list"):
                            exec(workflow_python("fetch"), {})
                url = "https://github.example/api/v3/repos/org/repo/pulls/7"
                self.assertEqual([call.args[0].full_url for call in get.call_args_list],
                                 [url, url + "/files?per_page=100&page=1", url + "/files?per_page=100&page=2", url])
                snapshots = list(root.glob("*/snapshot.json"))
                if second_page:
                    self.assertEqual(json.loads(snapshots[0].read_text()),
                                     dict(number=7, sha=SHA, base_sha="b" * 40, files=files))
                else:
                    self.assertEqual(snapshots, [])

    def test_read_only_permissions_and_token_boundary(self):
        snapshot, model_job = WORKFLOW.split("\n  check:\n", 1)
        permissions = re.findall(r"^ +[\w-]+: (read|write)$", WORKFLOW, re.M)
        self.assertEqual(permissions, ["read", "read", "read"])
        self.assertIn("permissions:\n  contents: read\n  pull-requests: read\n", snapshot)
        self.assertIn("permissions:\n      contents: read\n", model_job)
        self.assertNotIn("secrets.OPENAI_API_KEY", snapshot)
        self.assertIn("secrets.OPENAI_API_KEY", model_job)
        self.assertNotRegex(model_job, r"(?i)github\.token|secrets\.[\w_]*token|\b(?:gh|github)_token\b")
        self.assertIn("ref: ${{ needs.snapshot.outputs.base_sha }}", model_job)
        self.assertIn("persist-credentials: false", model_job)
        self.assertIn("$RUNNER_TEMP/docs-claims.", model_job)

    def test_pass_output_needs_the_last_step(self):
        self.assertIn("ok: ${{ steps.confirm.outputs.ok }}", WORKFLOW)
        self.assertTrue(WORKFLOW.split("      - name: ")[-1].startswith("Confirm verdict\n        id: confirm\n        env:"))

    def test_workflow_holds_after_crash_missing_or_stale_result(self):
        # Run the actual inline report step without Actions or network access.
        code = workflow_python("report")
        usable = dict(ok=True, title="Checked", head_sha=SHA, reasons=[], notes=[], verdicts=[],
                      result=dict(sha=SHA, articles={ARTICLE: submission()}))
        for status, result, expected in (("failure", usable, "false"), ("success", None, "false"),
                                         ("success", {**usable, "head_sha": "b" * 40}, "false"),
                                         ("success", {**usable, "result": None}, "false"),
                                         ("success", usable, "true")):
            with self.subTest(status=status, result=result), tempfile.TemporaryDirectory() as directory:
                root = Path(directory)
                if result is not None:
                    (root / "verdicts.json").write_text(json.dumps(result))
                env = dict(os.environ, WORK_DIR=directory, HEAD_SHA=SHA, SNAPSHOT_STATUS="success",
                           MODEL_STATUS=status, GITHUB_OUTPUT=str(root / "output"), GITHUB_STEP_SUMMARY=str(root / "summary"))
                subprocess.run([sys.executable, "-I", "-c", code], env=env, check=True, timeout=10)
                self.assertIn(f"ok={expected}\n", (root / "output").read_text())
                self.assertIn("Hold" if expected == "false" else "Pass", (root / "summary").read_text())
                self.assertEqual(json.loads((root / "verdicts.json").read_text())["ok"], expected == "true")


if __name__ == "__main__":
    unittest.main()
