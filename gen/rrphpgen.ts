// Copyright 2026 the robotraconteur_php authors. SPDX-License-Identifier: Apache-2.0
//
// rrphpgen: generates PHP thunk classes from Robot Raconteur service definitions (.robdef), for the PHP
// client runtime in ../src. Parsing and checking use the TypeScript port's parser and validators, in place.
//
//   node --experimental-transform-types --import ./gen/ts-resolve.mjs gen/rrphpgen.ts --outdir DIR [--namespace-prefix P]
//        [--include-path DIR]... file.robdef...
//
// Every named type in the output is fully qualified, so the runtime never resolves names.

import * as fs from "node:fs";
import * as path from "node:path";
import {
    parseServiceDefinition,
    type ConstantDefinition,
    type EntryDefinition,
    type MemberDefinition,
    type ServiceDefinition,
    type TypeDefinition
} from "../../robotraconteur_typescript/src/ServiceDefinition.ts";
import { verifyServiceDefinitions } from "../../robotraconteur_typescript/src/ServiceDefinitionValidators.ts";

const PRIMITIVES = new Set(["double", "single", "int8", "uint8", "int16", "uint16", "int32", "uint32", "int64",
    "uint64", "cdouble", "csingle", "bool"]);
const BUILTIN = new Set([...PRIMITIVES, "string", "varvalue", "varobject", "void"]);

// PHP reserved words that cannot be class names (case insensitive)
const RESERVED_CLASS = new Set(["abstract", "and", "array", "as", "bool", "break", "callable", "case", "catch", "class",
    "clone", "const", "continue", "declare", "default", "do", "echo", "else", "elseif", "empty", "enddeclare",
    "endfor", "endforeach", "endif", "endswitch", "endwhile", "enum", "eval", "exit", "extends", "false", "final",
    "finally", "float", "fn", "for", "foreach", "function", "global", "goto", "if", "implements", "include",
    "include_once", "instanceof", "insteadof", "int", "interface", "isset", "iterable", "list", "match", "mixed",
    "namespace", "never", "new", "null", "object", "or", "parent", "print", "private", "protected", "public",
    "readonly", "require", "require_once", "return", "self", "static", "string", "switch", "throw", "trait",
    "true", "try", "unset", "use", "var", "void", "while", "xor", "yield", "constants", "servicefactory"]);

export interface Options
{
    outdir: string;
    namespacePrefix: string;
    includePaths: string[];
    files: string[];
}

export function phpNamespace(defName: string, prefix: string): string
{
    const parts = defName.split(".").map((x) => x.charAt(0).toUpperCase() + x.slice(1));
    return (prefix ? prefix.replace(/\\+$/, "") + "\\" : "") + parts.join("\\");
}

export function className(name: string): string
{
    return RESERVED_CLASS.has(name.toLowerCase()) ? name + "_" : name;
}

/** The text of a type with every named type qualified */
export function typeString(t: TypeDefinition, def: ServiceDefinition): string
{
    let s = qualify(t.type, def);
    if (t.array === "array")
    {
        const n = t.arrayLength?.[0] ?? 0;
        s += n === 0 ? "[]" : t.arrayVarLength ? `[${n}-]` : `[${n}]`;
    }
    else if (t.array === "multidimarray")
    {
        const l = t.arrayLength ?? [];
        s += t.arrayVarLength || l.length === 0 ? "[*]" : l.length === 1 ? `[${l[0]},]` : `[${l.join(",")}]`;
    }
    if (t.container)
    {
        s += { list: "{list}", map_int32: "{int32}", map_string: "{string}", generator: "{generator}" }[t.container];
    }
    return s;
}

export function qualify(name: string, def: ServiceDefinition): string
{
    if (BUILTIN.has(name) || name.includes(".")) return name;
    const u = def.using.find((x) => x.unqualifiedName === name);
    return u ? u.qualifiedName : def.name + "." + name;
}

function phpString(s: string): string
{
    // Printable text in single quotes; anything with control characters in double quotes with escapes
    if (!/[\x00-\x1f\x7f]/.test(s)) return "'" + s.replace(/\\/g, "\\\\").replace(/'/g, "\\'") + "'";
    let o = "";
    for (const ch of s)
    {
        const c = ch.codePointAt(0)!;
        if (ch === "\\") o += "\\\\";
        else if (ch === '"') o += '\\"';
        else if (ch === "$") o += "\\$";
        else if (ch === "\n") o += "\\n";
        else if (ch === "\r") o += "\\r";
        else if (ch === "\t") o += "\\t";
        else if (c < 0x20 || c === 0x7f) o += "\\x" + c.toString(16).padStart(2, "0");
        else o += ch;
    }
    return '"' + o + '"';
}

/** A PHP literal for a JSON-like value */
function phpValue(v: unknown, indent = ""): string
{
    if (v === null || v === undefined) return "null";
    if (typeof v === "boolean") return v ? "true" : "false";
    if (typeof v === "number") return Number.isInteger(v) ? String(v) : String(v).includes("e") || String(v).includes(".") ? String(v) : String(v) + ".0";
    if (typeof v === "string") return phpString(v);
    if (Array.isArray(v))
    {
        if (v.length === 0) return "[]";
        return "[" + v.map((x) => phpValue(x, indent)).join(", ") + "]";
    }
    const entries = Object.entries(v as Record<string, unknown>);
    if (entries.length === 0) return "[]";
    const inner = indent + "    ";
    return "[\n" + entries.map(([k, x]) => `${inner}${phpString(k)} => ${phpValue(x, inner)},`).join("\n") + `\n${indent}]`;
}

/** The PHP type for documentation (@var, @param, @return) */
function phpDocType(t: TypeDefinition, def: ServiceDefinition, prefix: string): string
{
    if (t.container === "generator") return "\\RobotRaconteur\\GeneratorClient";
    if (t.container) return "array|null";
    if (t.array === "multidimarray") return "\\RobotRaconteur\\MultiDimArray";
    const scalar = (): string =>
    {
        switch (t.type)
        {
        case "double": case "single": return "float";
        case "uint64": return "int|string";
        case "int8": case "uint8": case "int16": case "uint16": case "int32": case "uint32": case "int64": return "int";
        case "bool": return "bool";
        case "cdouble": case "csingle": return "\\RobotRaconteur\\Complex";
        case "string": return "string";
        case "varvalue": return "\\RobotRaconteur\\VarValue|null";
        case "void": return "void";
        case "varobject": return "\\RobotRaconteur\\ServiceStub";
        }
        const q = qualify(t.type, def);
        const i = q.lastIndexOf(".");
        return "\\" + phpNamespace(q.substring(0, i), prefix) + "\\" + className(q.substring(i + 1));
    };
    const s = scalar();
    if (t.array === "array") return s.includes("|") ? "array" : s + "[]";
    return s;
}

/**
 * A constant's value as a PHP constant expression, or undefined if it cannot be one. Structure constants
 * ({field: other_constant, ...}) become arrays of the other constants of the same class.
 */
function constantValue(c: ConstantDefinition, names: Set<string>): string | undefined
{
    const v = c.value.trim();
    if (c.type.type === "struct")
    {
        const m = /^\{(.*)\}$/s.exec(v);
        if (!m) return undefined;
        const fields = m[1]!.trim() === "" ? [] : m[1]!.split(",").map((x) => /^\s*(\w+)\s*:\s*(\w+)\s*$/.exec(x));
        if (fields.some((x) => !x || !names.has(x[2]!))) return undefined;
        return "[" + fields.map((x) => `${phpString(x![1]!)} => self::${x![2]}`).join(", ") + "]";
    }
    if (c.type.type === "string")
    {
        try
        {
            return phpString(JSON.parse(v) as string);
        }
        catch
        {
            return undefined;
        }
    }
    if (!PRIMITIVES.has(c.type.type)) return undefined;
    const num = (x: string): string | undefined =>
    {
        x = x.trim();
        if (/^[+-]?0x[0-9a-fA-F]+$/.test(x)) return x.replace(/^\+/, "");
        if (/^[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?$/.test(x)) return x.replace(/^\+/, "");
        return undefined;
    };
    if (c.type.array)
    {
        const m = /^\{(.*)\}$/s.exec(v);
        if (!m) return undefined;
        const items = m[1]!.trim() === "" ? [] : m[1]!.split(",").map(num);
        if (items.some((x) => x === undefined)) return undefined;
        return "[" + items.join(", ") + "]";
    }
    return num(v);
}

function docComment(lines: string[], indent: string): string
{
    if (lines.length === 0) return "";
    return `${indent}/**\n` + lines.map((l) => `${indent} *${l ? " " + l : ""}\n`).join("") + `${indent} */\n`;
}

function docString(s: string | undefined): string[]
{
    return s ? s.split("\n").map((x) => x.replace(/\*\//g, "* /")) : [];
}

function header(ns: string, def: ServiceDefinition): string
{
    return `<?php\n// Generated by rrphpgen from service definition ${def.name}. Do not edit.\n\ndeclare(strict_types=1);\n\nnamespace ${ns};\n\n`;
}

function constantsBlock(constants: ConstantDefinition[], indent: string): string
{
    let s = "";
    const names = new Set(constants.map((c) => c.name));
    for (const c of constants)
    {
        const v = constantValue(c, names);
        if (v === undefined)
        {
            s += `${indent}// constant ${c.name} (${c.type.type}) = ${c.value.replace(/\n/g, " ")} is not generated\n`;
            continue;
        }
        s += docComment(docString(c.docString), indent);
        s += `${indent}public const ${c.name} = ${v};\n`;
    }
    return s;
}

function fieldTypes(e: EntryDefinition, def: ServiceDefinition): Record<string, string>
{
    const o: Record<string, string> = {};
    for (const m of e.members) o[m.name] = typeString(m.type!, def);
    return o;
}

function valueClass(ns: string, def: ServiceDefinition, e: EntryDefinition, base: string, prefix: string): string
{
    let s = header(ns, def);
    s += docComment([...docString(e.docString), ...(e.docString ? [""] : []), `${base} ${def.name}.${e.name}`], "");
    s += `final class ${className(e.name)} extends \\RobotRaconteur\\${base}\n{\n`;
    s += `    public const RR_TYPE = ${phpString(def.name + "." + e.name)};\n`;
    s += constantsBlock(e.constants, "    ");
    for (const m of e.members)
    {
        s += "\n" + docComment([...docString(m.docString), `@var ${phpDocType(m.type!, def, prefix)} ${typeString(m.type!, def)}`], "    ");
        s += `    public mixed $${m.name} = null;\n`;
    }
    s += "}\n";
    return s;
}

function direction(m: MemberDefinition): [boolean, boolean]
{
    const mods = m.modifiers ?? [];
    return [!mods.includes("writeonly"), !mods.includes("readonly")];
}

function phpParam(name: string): string
{
    return name === "this" ? "$this_" : "$" + name;
}

function stubClass(ns: string, def: ServiceDefinition, o: EntryDefinition, prefix: string): string
{
    const members: Record<string, unknown[]> = {};
    const props: string[] = [];
    let methods = "";
    for (const m of o.members)
    {
        const doc = docString(m.docString);
        switch (m.kind)
        {
        case "property":
            {
                const [r, w] = direction(m);
                members[m.name] = ["property", typeString(m.type!, def), r, w];
                const access = r && w ? "property" : r ? "property-read" : "property-write";
                props.push(`@${access} ${phpDocType(m.type!, def, prefix)} $${m.name} ${typeString(m.type!, def)}${doc.length ? " " + doc.join(" ") : ""}`);
                break;
            }
        case "function":
            {
                const params: Record<string, string> = {};
                for (const p of m.parameters!) params[p.name] = typeString(p.type, def);
                const ret = typeString(m.type!, def);
                members[m.name] = ["function", ret, params];
                const call = m.parameters!.filter((p) => p.type.container !== "generator");
                const gen = ret.endsWith("{generator}") || m.parameters!.some((p) => p.type.container === "generator");
                const lines = [...doc, ...(doc.length ? [""] : [])];
                for (const p of call) lines.push(`@param ${phpDocType(p.type, def, prefix)} ${phpParam(p.name)} ${typeString(p.type, def)}`);
                lines.push(`@return ${gen ? "\\RobotRaconteur\\GeneratorClient" : ret === "void" ? "void" : phpDocType(m.type!, def, prefix)}`);
                methods += "\n" + docComment(lines, "    ");
                const args = call.map((p) => phpParam(p.name));
                const sig = args.map((a) => `mixed ${a}`).join(", ");
                if (ret === "void" && !gen)
                {
                    methods += `    public function ${m.name}(${sig}): void\n    {\n        $this->rrCall(${phpString(m.name)}, [${args.join(", ")}]);\n    }\n`;
                }
                else
                {
                    methods += `    public function ${m.name}(${sig}): mixed\n    {\n        return $this->rrCall(${phpString(m.name)}, [${args.join(", ")}]);\n    }\n`;
                }
                break;
            }
        case "objref":
            {
                const t = typeString(m.type!, def);
                members[m.name] = ["objref", t];
                const indexed = m.type!.array === "array" || m.type!.container === "map_int32" || m.type!.container === "map_string";
                const target = m.type!.type === "varobject" ? "\\RobotRaconteur\\ServiceStub" : (() =>
                {
                    const q = qualify(m.type!.type, def);
                    const i = q.lastIndexOf(".");
                    return "\\" + phpNamespace(q.substring(0, i), prefix) + "\\" + className(q.substring(i + 1)) + "Stub";
                })();
                const idx = m.type!.container === "map_string" ? "string" : "int";
                methods += "\n" + docComment([...doc, ...(doc.length ? [""] : []), ...(indexed ? [`@param ${idx} $index`] : []), `@return ${target}`], "    ");
                methods += indexed
                    ? `    public function get_${m.name}(${idx} $index): \\RobotRaconteur\\ServiceStub\n    {\n        return $this->rrGetObjRef(${phpString(m.name)}, $index);\n    }\n`
                    : `    public function get_${m.name}(): \\RobotRaconteur\\ServiceStub\n    {\n        return $this->rrGetObjRef(${phpString(m.name)});\n    }\n`;
                break;
            }
        case "wire":
            {
                const [r, w] = direction(m);
                members[m.name] = ["wire", typeString(m.type!, def), r, w];
                props.push(`@property-read \\RobotRaconteur\\WireClient $${m.name} wire ${typeString(m.type!, def)}${doc.length ? " " + doc.join(" ") : ""}`);
                break;
            }
        default:
            members[m.name] = [m.kind];
        }
    }
    let s = header(ns, def);
    s += docComment([...docString(o.docString), ...(o.docString ? [""] : []), `Client stub for object ${def.name}.${o.name}`, ...(props.length ? [""] : []), ...props], "");
    s += `class ${className(o.name)}Stub extends \\RobotRaconteur\\ServiceStub\n{\n`;
    s += `    public const RR_TYPE = ${phpString(def.name + "." + o.name)};\n`;
    s += `    public const RR_MEMBERS = ${phpValue(members, "    ")};\n`;
    s += constantsBlock(o.constants, "    ");
    s += methods;
    s += "}\n";
    return s;
}

/** Every generated PHP file of one service definition, by path relative to outdir */
export function generate(def: ServiceDefinition, prefix: string): Map<string, string>
{
    const ns = phpNamespace(def.name, prefix);
    const dir = ns.split("\\").join("/");
    const files = new Map<string, string>();
    const types: Record<string, unknown> = {};
    const exceptions: Record<string, string> = {};
    const fq = (n: string) => "\\" + ns + "\\" + n;

    for (const [list, base, kind] of [[def.structures, "Structure", "struct"], [def.pods, "Pod", "pod"], [def.namedArrays, "NamedArray", "namedarray"]] as const)
    {
        for (const e of list)
        {
            files.set(`${dir}/${className(e.name)}.php`, valueClass(ns, def, e, base, prefix));
            types[def.name + "." + e.name] = [kind, `@@${fq(className(e.name))}::class`, fieldTypes(e, def)];
        }
    }
    for (const e of def.enums)
    {
        let s = header(ns, def);
        s += docComment([...docString(e.docString), ...(e.docString ? [""] : []), `enum ${def.name}.${e.name}`], "");
        s += `final class ${className(e.name)}\n{\n`;
        for (const v of e.values)
        {
            s += docComment(docString(v.docString), "    ");
            s += `    public const ${v.name} = ${v.value};\n`;
        }
        s += "}\n";
        files.set(`${dir}/${className(e.name)}.php`, s);
        types[def.name + "." + e.name] = ["enum", `@@${fq(className(e.name))}::class`, Object.fromEntries(e.values.map((v) => [v.name, v.value]))];
    }
    for (const x of def.exceptions)
    {
        let s = header(ns, def);
        s += docComment([...docString(x.docString), ...(x.docString ? [""] : []), `exception ${def.name}.${x.name}`], "");
        s += `class ${className(x.name)} extends \\RobotRaconteur\\RobotRaconteurRemoteException\n{\n`;
        s += `    public const ERROR_NAME = ${phpString(def.name + "." + x.name)};\n}\n`;
        files.set(`${dir}/${className(x.name)}.php`, s);
        exceptions[def.name + "." + x.name] = `@@${fq(className(x.name))}::class`;
    }
    for (const o of def.objects)
    {
        files.set(`${dir}/${className(o.name)}Stub.php`, stubClass(ns, def, o, prefix));
        types[def.name + "." + o.name] = ["object", `@@${fq(className(o.name))}Stub::class`, null];
    }
    if (def.constants.length > 0)
    {
        let s = header(ns, def);
        s += `/** Constants of service definition ${def.name} */\nfinal class Constants\n{\n` + constantsBlock(def.constants, "    ") + "}\n";
        files.set(`${dir}/Constants.php`, s);
    }

    // Class references are marked "@@" in the value, and written as unquoted, unescaped ::class expressions
    const lit = (v: unknown, i: string) => phpValue(v, i).replace(/'@@([^']*)'/g, (_, x: string) => x.replace(/\\\\/g, "\\"));
    let f = header(ns, def);
    f += `/** The types of service definition ${def.name}, for \\RobotRaconteur\\TypeRegistry */\nfinal class ServiceFactory\n{\n`;
    f += `    public const SERVICE_NAME = ${phpString(def.name)};\n`;
    f += `    public const IMPORTS = ${phpValue(def.imports)};\n`;
    f += `    public const TYPES = ${lit(types, "    ")};\n`;
    f += `    public const EXCEPTIONS = ${lit(exceptions, "    ")};\n`;
    f += "}\n";
    files.set(`${dir}/ServiceFactory.php`, f);
    return files;
}

/** autoload.php: loads the generated classes on demand and registers every ServiceFactory */
export function autoloadFile(defs: ServiceDefinition[], prefix: string): string
{
    const namespaces = defs.map((d) => phpNamespace(d.name, prefix));
    let s = "<?php\n// Generated by rrphpgen. Do not edit.\n// Require this file (after the runtime's src/autoload.php) to use the generated stubs.\n\ndeclare(strict_types=1);\n\n";
    s += "spl_autoload_register(static function (string $class): void {\n";
    s += `    static $namespaces = ${phpValue(Object.fromEntries(namespaces.map((n) => [n.toLowerCase() + "\\", true])), "    ")};\n`;
    s += "    $i = strrpos($class, '\\\\');\n";
    s += "    if ($i === false || !isset($namespaces[strtolower(substr($class, 0, $i + 1))])) {\n        return;\n    }\n";
    s += "    $file = __DIR__ . '/' . str_replace('\\\\', '/', $class) . '.php';\n";
    s += "    if (is_file($file)) {\n        require $file;\n    }\n});\n\n";
    for (const n of namespaces) s += `\\RobotRaconteur\\TypeRegistry::default()->register(\\${n}\\ServiceFactory::class);\n`;
    return s;
}

function parseArgs(argv: string[]): Options
{
    const o: Options = { outdir: "", namespacePrefix: "", includePaths: [], files: [] };
    for (let i = 0; i < argv.length; i++)
    {
        const a = argv[i]!;
        const next = () =>
        {
            const v = argv[++i];
            if (v === undefined) throw new Error(`${a} needs a value`);
            return v;
        };
        if (a === "--outdir") o.outdir = next();
        else if (a === "--namespace-prefix") o.namespacePrefix = next();
        else if (a === "--include-path") o.includePaths.push(next());
        else if (a.startsWith("--")) throw new Error(`Unknown option ${a}`);
        else o.files.push(a);
    }
    if (!o.outdir || o.files.length === 0) throw new Error("Usage: rrphpgen --outdir DIR [--namespace-prefix P] [--include-path DIR]... file.robdef...");
    return o;
}

/** Load the given robdefs and the imports they need from the include paths */
export function loadDefinitions(files: string[], includePaths: string[]): { defs: ServiceDefinition[]; generate: Set<string> }
{
    const defs = new Map<string, ServiceDefinition>();
    const gen = new Set<string>();
    const load = (file: string): ServiceDefinition =>
    {
        let d: ServiceDefinition;
        try
        {
            d = parseServiceDefinition(fs.readFileSync(file, "utf8"));
        }
        catch (e)
        {
            throw new Error(`${file}: ${(e as Error).message}`);
        }
        if (defs.has(d.name)) throw new Error(`${file}: service definition ${d.name} given twice`);
        defs.set(d.name, d);
        return d;
    };
    for (const f of files) gen.add(load(f).name);

    // Imports not given on the command line are found as <name>.robdef in the include paths
    let missing: string[];
    while ((missing = [...defs.values()].flatMap((d) => d.imports).filter((i) => !defs.has(i))).length > 0)
    {
        const name = missing[0]!;
        const file = includePaths.map((p) => path.join(p, name + ".robdef")).find((p) => fs.existsSync(p));
        if (!file) throw new Error(`Imported service definition ${name} not found (use --include-path)`);
        load(file);
    }
    return { defs: [...defs.values()], generate: gen };
}

export function main(argv: string[]): number
{
    let o: Options;
    try
    {
        o = parseArgs(argv);
        const { defs, generate: gen } = loadDefinitions(o.files, o.includePaths);
        verifyServiceDefinitions(defs);
        const out = defs.filter((d) => gen.has(d.name));
        for (const d of out)
        {
            for (const [rel, text] of generate(d, o.namespacePrefix))
            {
                const p = path.join(o.outdir, rel);
                fs.mkdirSync(path.dirname(p), { recursive: true });
                fs.writeFileSync(p, text);
            }
        }
        fs.mkdirSync(o.outdir, { recursive: true });
        fs.writeFileSync(path.join(o.outdir, "autoload.php"), autoloadFile(out, o.namespacePrefix));
        console.log(`rrphpgen: generated ${out.map((d) => d.name).join(", ")} in ${o.outdir}`);
        return 0;
    }
    catch (e)
    {
        console.error("rrphpgen: " + (e as Error).message);
        return 1;
    }
}

if (process.argv[1] && path.resolve(process.argv[1]) === path.resolve(new URL(import.meta.url).pathname))
{
    process.exitCode = main(process.argv.slice(2));
}
