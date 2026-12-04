// Build do harness: Vite + plugin React + Tailwind 4 (o CSS REAL do app). As dependências ficam
// em .deps/ (gitignored) para não criar node_modules na raiz do repo; um plugin re-ancora a
// resolução dos imports "nus" (react, radix-ui, lucide-react...) nessa pasta.
import path from 'node:path';
import { fileURLToPath } from 'node:url';
const aqui = path.dirname(fileURLToPath(import.meta.url));
const deps = path.join(aqui, '.deps');
const raiz = path.resolve(aqui, '../..');
const imp = (p) => import(path.join(deps, 'node_modules', p));
const { build } = await imp('vite/dist/node/index.js');
const react = (await imp('@vitejs/plugin-react/dist/index.js')).default;
const tailwind = (await imp('@tailwindcss/vite/dist/index.mjs')).default;
const ancora = path.join(deps, 'ancora.js');
const { createRequire } = await import('node:module');
const req = createRequire(ancora);

// Tailwind resolve `@import "tailwindcss"`/`@plugin` pelo próprio resolvedor (não o do Vite): gera uma
// cópia do inertia.css REAL só com esses dois caminhos (e os @import relativos) apontados para absoluto.
import fs from 'node:fs';
{
  const css = path.join(raiz, 'resources/css');
  let src = fs.readFileSync(path.join(css, 'inertia.css'), 'utf8');
  src = src.replace('@import "tailwindcss";', `@import "${path.join(deps, 'node_modules/tailwindcss/index.css')}";`)
    .replace('@plugin "@tailwindcss/typography";', `@plugin "${req.resolve('@tailwindcss/typography')}";`)
    .replace(/@import "\.\/([^"]+)"/g, (_, f) => `@import "${path.join(css, f)}"`);
  fs.writeFileSync(path.join(aqui, 'harness/_inertia-gerado.css'), src);
}

const reancorar = {
  name: 'reancorar-deps', enforce: 'pre',
  async resolveId(id, importer, opts) {
    if (id === '@inertiajs/react') return path.join(aqui, 'harness/inertia-mock.tsx');
    if (!importer || id.startsWith('.') || id.startsWith('/') || id.startsWith('\0') || id.startsWith('@/') || id.includes(':')) return null;
    try { return req.resolve(id); } catch { return this.resolve(id, ancora, { ...opts, skipSelf: true }); }
  },
};

await build({
  configFile: false,
  root: path.join(aqui, 'harness'),
  base: './',
  logLevel: 'warn',
  plugins: [reancorar, react(), tailwind()],
  resolve: { alias: { '@': path.join(raiz, 'resources/js') }, dedupe: ['react', 'react-dom'] },
  build: { outDir: path.join(aqui, 'dist'), emptyOutDir: true, minify: false, sourcemap: false },
});
console.log('build ok ->', path.join(aqui, 'dist'));
