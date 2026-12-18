// Build tài nguyên frontend (chỉ cần khi sửa frontend/src). Kết quả đã được commit sẵn trong public/assets.
//   cd frontend && npm ci && npm run build
import { build } from 'esbuild';
import { copyFileSync, mkdirSync, readdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const pub = join(here, '..', 'public', 'assets');

await build({
  entryPoints: [join(here, 'src', 'viewer3d.js')],
  outfile: join(pub, 'js', 'viewer3d.js'),
  bundle: true,
  format: 'esm',
  minify: true,
  target: ['es2020'],
  legalComments: 'eof',
  logLevel: 'info',
});

// Font tự host (Be Vietnam Pro, Playfair Display) - chỉ subset latin + vietnamese, không phụ thuộc CDN
const fontsOut = join(pub, 'fonts');
mkdirSync(fontsOut, { recursive: true });
const pick = [
  ['be-vietnam-pro', ['400-normal', '500-normal', '600-normal', '700-normal']],
  ['playfair-display', ['500-normal', '600-normal', '700-normal', '500-italic']],
];
for (const [pkg, weights] of pick) {
  const dir = join(here, 'node_modules', '@fontsource', pkg, 'files');
  for (const f of readdirSync(dir)) {
    if (f.endsWith('.woff2') && weights.some((w) => f.endsWith(w + '.woff2')) && (f.includes('-latin-') || f.includes('-vietnamese-')) && !f.includes('latin-ext')) {
      copyFileSync(join(dir, f), join(fontsOut, f));
    }
  }
}
console.log('Đã copy font vào public/assets/fonts');
