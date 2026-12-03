// LAB-01: solo lectura de archivos explícitos. No importa código del ERP, no usa red/SQL.
// node docs/lab01/verify-transfer.mjs <raiz> <manifiesto> <sha256-manifiesto>
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';

try {
    const [rootArg, manifestArg, expected] = process.argv.slice(2);
    if (!rootArg || !manifestArg || !/^[a-f0-9]{64}$/.test(expected ?? '') || process.argv.length !== 5) {
        throw new Error('Argumentos incompletos: raíz, manifiesto y SHA-256 obtenido por canal revisado.');
    }
    const digest = b => crypto.createHash('sha256').update(b).digest('hex');
    const noLinks = absolute => {
        const parsed = path.parse(absolute);
        let current = parsed.root;
        for (const part of absolute.slice(parsed.root.length).split(path.sep).filter(Boolean)) {
            current = path.join(current, part);
            if (fs.lstatSync(current).isSymbolicLink()) throw new Error('Enlace o junction rechazado.');
        }
    };
    const root = path.resolve(rootArg);
    const manifestPath = path.resolve(manifestArg);
    noLinks(root); noLinks(manifestPath);
    const raw = fs.readFileSync(manifestPath);
    if (digest(raw) !== expected) throw new Error('Manifiesto distinto del hash autorizado.');
    const manifest = JSON.parse(raw.toString('utf8'));
    if (manifest.contract !== 'LAB-01-transfer-v1' || !Array.isArray(manifest.files) || !manifest.files.length) {
        throw new Error('Contrato de manifiesto inválido.');
    }
    const seen = new Set();
    for (const file of manifest.files) {
        const p = file.path;
        if (typeof p !== 'string' || !/^[A-Za-z0-9_./-]+$/.test(p) || p.startsWith('/') || p.split('/').some(x => !x || x === '.' || x === '..')) {
            throw new Error('Ruta no permitida.');
        }
        const key = p.toLowerCase();
        if (seen.has(key)) throw new Error('Ruta duplicada o colisión de mayúsculas.');
        seen.add(key);
        if (p.split('/').some(x => /^\.(env|git|agents|codex|aws|opencode)(\.|$)/i.test(x)) || /(^|\/)(vendor|node_modules)(\/|$)/i.test(p)) {
            throw new Error('Categoría excluida presente en manifiesto.');
        }
        if (!Number.isSafeInteger(file.bytes) || file.bytes < 0 || !/^[a-f0-9]{64}$/.test(file.sha256)) throw new Error('Metadatos inválidos.');
        const target = path.join(root, ...p.split('/'));
        noLinks(target);
        const stat = fs.lstatSync(target);
        if (!stat.isFile() || stat.nlink !== 1 || stat.size !== file.bytes) throw new Error('Tipo, enlaces físicos o tamaño inesperados: ' + p);
        if (digest(fs.readFileSync(target)) !== file.sha256) throw new Error('Contenido distinto: ' + p);
    }
    // No enumera ni abre los archivos excluidos. No autoriza copiar el resto del árbol.
    console.log(JSON.stringify({manifest_integrity: 'ok', listed_files: seen.size, scope: 'solo rutas enumeradas; no certifica privacidad ni ausencia de archivos extra'}));
} catch (error) {
    console.error('LAB-01 RECHAZADO: ' + (error instanceof Error ? error.message : 'error de verificación'));
    process.exitCode = 1;
}
