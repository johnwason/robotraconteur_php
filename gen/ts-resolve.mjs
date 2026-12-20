// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
// Lets Node (>= 22.18, with --experimental-transform-types) import the TypeScript port's sources in place:
// - they import each other as "./X.js", which exists only as "./X.ts";
// - they import type-only names in value imports (their bundler drops them, Node cannot), so imports in those
//   files become namespace imports, and a type-only name becomes an unused undefined constant.
import { register } from "node:module";

register("data:text/javascript," + encodeURIComponent(`
export async function resolve(specifier, context, next) {
    try {
        return await next(specifier, context);
    } catch (e) {
        if (specifier.endsWith(".js") && (specifier.startsWith(".") || specifier.startsWith("/"))) {
            return next(specifier.slice(0, -3) + ".ts", context);
        }
        throw e;
    }
}

let n = 0;
export async function load(url, context, next) {
    const r = await next(url, context);
    if (!url.includes("/robotraconteur_typescript/src/") || !url.endsWith(".ts")) return r;
    let src = typeof r.source === "string" ? r.source : new TextDecoder().decode(r.source);
    src = src.replace(/^import\\s*\\{([^}]*)\\}\\s*from\\s*(["'][^"']+["']);?/gm, (_, names, from) => {
        const m = "__rrphpgen_import_" + (n++);
        const parts = names.split(",").map((x) => x.trim()).filter((x) => x && !x.startsWith("type "))
            .map((x) => x.replace(/\\s+as\\s+/, ": "));
        return "import * as " + m + " from " + from + "; const { " + parts.join(", ") + " } = " + m + ";";
    });
    return { ...r, source: src };
}
`));
