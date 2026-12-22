/**
 * Builds the backend assets: TypeScript to ES modules (one file per module, imports stay external) and SCSS to CSS.
 * Usage: node Build/Scripts/build-assets.mjs [--watch]
 */
import {readdirSync, watch, writeFileSync, mkdirSync} from 'node:fs';
import {basename, dirname, join, resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import * as esbuild from 'esbuild';
import * as sass from 'sass';
import browserslist from 'browserslist';
import {browserslistToTargets, transform} from 'lightningcss';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const paths = {
  typescript: join(root, 'Resources/Private/JavaScript/Backend'),
  javascript: join(root, 'Resources/Public/JavaScript/Backend'),
  scss: join(root, 'Resources/Private/Scss/Backend'),
  css: join(root, 'Resources/Public/Css/Backend'),
};
const watchMode = process.argv.includes('--watch');

const javascriptOptions = {
  entryPoints: readdirSync(paths.typescript).filter(file => file.endsWith('.ts') && !file.endsWith('.d.ts')).map(file => join(paths.typescript, file)),
  outdir: paths.javascript,
  bundle: false,
  format: 'esm',
  target: 'es2020',
  minify: true,
  legalComments: 'none',
  tsconfig: join(root, 'tsconfig.json'),
  logLevel: 'info',
};

function buildCss() {
  const targets = browserslistToTargets(browserslist(undefined, {path: root}));

  readdirSync(paths.scss).filter(file => file.endsWith('.scss') && !file.startsWith('_')).forEach(file => {
    const source = join(paths.scss, file);
    const target = join(paths.css, basename(file, '.scss') + '.css');
    const compiled = sass.compile(source, {style: 'expanded'});
    const {code} = transform({filename: target, code: Buffer.from(compiled.css), minify: true, targets});

    mkdirSync(paths.css, {recursive: true});
    writeFileSync(target, code);
    console.log(`  ${target.replace(root + '/', '')}`);
  });
}

if (watchMode) {
  const context = await esbuild.context(javascriptOptions);
  await context.watch();
  buildCss();
  watch(paths.scss, {recursive: true}, () => {
    try {
      buildCss();
    } catch (error) {
      console.error(error.message);
    }
  });
  console.log('Watching for changes...');
} else {
  await esbuild.build(javascriptOptions);
  buildCss();
}
