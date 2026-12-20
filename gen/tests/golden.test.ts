// Golden-file test: rrphpgen output for gen/tests/data/experimental.golden.robdef must match gen/tests/golden/.
// Regenerate the golden files with RRPHPGEN_UPDATE_GOLDEN=1 after a deliberate change, and review the diff.

import assert from "node:assert/strict";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import { test } from "node:test";
import { main } from "../rrphpgen.ts";

const here = path.dirname(new URL(import.meta.url).pathname);
const golden = path.join(here, "golden");
const rrRobdef = process.env.RR_ROBDEF_DIR ?? path.join(here, "..", "..", "..", "robotraconteur", "test", "robdef");

function listFiles(dir: string, base = dir): string[]
{
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) =>
        e.isDirectory() ? listFiles(path.join(dir, e.name), base) : [path.relative(base, path.join(dir, e.name))]).sort();
}

test("generated PHP matches the golden files", () =>
{
    const out = fs.mkdtempSync(path.join(os.tmpdir(), "rrphpgen-"));
    try
    {
        const rc = main(["--outdir", out, "--include-path", rrRobdef, path.join(here, "data", "experimental.golden.robdef")]);
        assert.equal(rc, 0);
        // Only the requested definition is generated, not its imports
        const files = listFiles(out).filter((f) => f !== "autoload.php");
        assert.ok(files.length > 0);
        assert.ok(files.every((f) => f.startsWith("Experimental/Golden/")), files.join(", "));
        if (process.env.RRPHPGEN_UPDATE_GOLDEN)
        {
            fs.rmSync(golden, { recursive: true, force: true });
            fs.cpSync(out, golden, { recursive: true });
        }
        assert.deepEqual(listFiles(out), listFiles(golden));
        for (const f of listFiles(golden))
            assert.equal(fs.readFileSync(path.join(out, f), "utf8"), fs.readFileSync(path.join(golden, f), "utf8"), f);
    }
    finally
    {
        fs.rmSync(out, { recursive: true, force: true });
    }
});

test("an invalid definition is rejected", () =>
{
    const out = fs.mkdtempSync(path.join(os.tmpdir(), "rrphpgen-"));
    const bad = path.join(out, "bad.robdef");
    fs.writeFileSync(bad, "service experimental.bad\n\nobject o\n    property nosuchtype p\nend\n");
    try
    {
        const err = console.error;
        console.error = () => {};
        try { assert.notEqual(main(["--outdir", path.join(out, "gen"), bad]), 0); }
        finally { console.error = err; }
    }
    finally
    {
        fs.rmSync(out, { recursive: true, force: true });
    }
});
