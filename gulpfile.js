/**
 * Gulpfile for Supercharger Plugin
 *
 * Handles:
 * - SCSS compilation and minification
 * - JavaScript minification
 * - Google Fonts list fetching
 * - Translation tasks
 *
 * Release ZIPs are produced by bin/build-zips.mjs (npm run build:free /
 * build:pro / build:all), which runs the relevant gulp tasks first.
 *
 * @author Code Supply Co.
 * @version 1.0.0
 */

import fs from 'fs';
import path from 'path';
import https from 'https';
import gulp from 'gulp';
import gulpNotify from 'gulp-notify';
import gulpPlumber from 'gulp-plumber';
import gulpSass from 'gulp-sass';
import * as sassCompiler from 'sass-embedded';
import autoprefixer from 'gulp-autoprefixer';
import postcss from 'gulp-postcss';
import cssnano from 'cssnano';
import rename from 'gulp-rename';
import sourcemaps from 'gulp-sourcemaps';
import terser from 'gulp-terser';
import babel from 'gulp-babel';
import sort from 'gulp-sort';
import wpPot from 'gulp-wp-pot';
import { exec } from 'child_process';
import concat from 'gulp-concat';
import { rollup } from 'rollup';
import rollupBabel from '@rollup/plugin-babel';
import { nodeResolve } from '@rollup/plugin-node-resolve';
import { fileURLToPath } from 'url';
import { dirname } from 'path';

// Get __dirname equivalent in ES modules
const __filename = fileURLToPath(import.meta.url);
const __dirname = dirname(__filename);

const sass = gulpSass(sassCompiler);

// Load package.json for all configuration
const packageJson = JSON.parse(fs.readFileSync('./package.json', 'utf8'));

// Configure gulp-notify to suppress sound errors
gulpNotify.logLevel(0);

/**
 * Error Handler for gulp-plumber
 */
function errorHandler(err) {
  console.error(err);
  this.emit('end');
}

// =============================================================================
// SCSS COMPILATION
// =============================================================================

/**
 * Compile SCSS to CSS
 */
gulp.task('scss', function () {
  return gulp
    .src('assets/src/scss/main.scss')
    .pipe(gulpPlumber({ errorHandler: errorHandler }))
    .pipe(sourcemaps.init())
    .pipe(
      sass({
        outputStyle: 'expanded',
        silenceDeprecations: ['legacy-js-api'],
      }).on('error', sass.logError)
    )
    .pipe(
      autoprefixer({
        cascade: false,
        overrideBrowserslist: ['last 2 versions', '> 1%', 'not dead'],
      })
    )
    .pipe(sourcemaps.write('.'))
    .pipe(gulp.dest('assets/dist/css'))
    .pipe(
      gulpNotify({
        message: '✅ SCSS compiled successfully',
        onLast: true,
      })
    );
});

/**
 * Minify CSS
 */
gulp.task('scss:min', function () {
  return gulp
    .src('assets/dist/css/main.css')
    .pipe(gulpPlumber({ errorHandler: errorHandler }))
    .pipe(postcss([cssnano({ preset: 'default' })]))
    .pipe(rename({ suffix: '.min' }))
    .pipe(gulp.dest('assets/dist/css'))
    .pipe(
      gulpNotify({
        message: '✅ CSS minified successfully',
        onLast: true,
      })
    );
});

/**
 * Build all CSS (compile + minify)
 */
gulp.task('css', gulp.series('scss', 'scss:min'));

// =============================================================================
// MODULE ASSETS
// =============================================================================

/**
 * Compile module SCSS files
 * Processes all modules/MODULE/assets/scss/FILE.scss files
 */
gulp.task('modules:scss', function () {
  return gulp
    .src(['modules/*/assets/scss/*.scss', 'pro/modules/*/assets/scss/*.scss'], { base: '.' })
    .pipe(gulpPlumber({ errorHandler: errorHandler }))
    .pipe(sourcemaps.init())
    .pipe(
      sass({
        outputStyle: 'expanded',
        silenceDeprecations: ['legacy-js-api'],
      }).on('error', sass.logError)
    )
    .pipe(
      autoprefixer({
        cascade: false,
        overrideBrowserslist: ['last 2 versions', '> 1%', 'not dead'],
      })
    )
    .pipe(sourcemaps.write('.'))
    .pipe(
      rename(function (filePath) {
        filePath.dirname = filePath.dirname.replace(`${path.sep}scss`, `${path.sep}css`);
      })
    )
    .pipe(gulp.dest('.'))
    .pipe(
      gulpNotify({
        message: '✅ Module SCSS compiled successfully',
        onLast: true,
      })
    );
});

/**
 * Minify module CSS files
 */
gulp.task('modules:scss:min', function () {
  return gulp
    .src(
      [
        'modules/*/assets/css/*.css',
        'pro/modules/*/assets/css/*.css',
        '!modules/*/assets/css/*.min.css',
        '!pro/modules/*/assets/css/*.min.css',
      ],
      { base: '.' }
    )
    .pipe(gulpPlumber({ errorHandler: errorHandler }))
    .pipe(postcss([cssnano({ preset: 'default' })]))
    .pipe(rename({ suffix: '.min' }))
    .pipe(gulp.dest('.'))
    .pipe(
      gulpNotify({
        message: '✅ Module CSS minified successfully',
        onLast: true,
      })
    );
});

/**
 * Process module JavaScript files with Rollup
 * Bundles ES6 modules from module.src.js and outputs to module.js
 */
gulp.task('modules:js', async function () {
  const moduleRoots = ['modules', 'pro/modules'];
  const moduleFiles = [];

  for (const modulesPath of moduleRoots) {
    if (!fs.existsSync(modulesPath)) {
      continue;
    }

    const files = fs
      .readdirSync(modulesPath)
      .filter(dir => {
        const moduleSrcPath = path.join(modulesPath, dir, 'assets', 'js', 'module.src.js');

        return fs.existsSync(moduleSrcPath);
      })
      .map(dir => ({
        input: path.join(modulesPath, dir, 'assets', 'js', 'module.src.js'),
        output: path.join(modulesPath, dir, 'assets', 'js', 'module.js'),
        moduleName: `${modulesPath}/${dir}`,
      }));

    moduleFiles.push(...files);
  }

  if (moduleFiles.length === 0) {
    console.log('ℹ️ No modules with module.src.js found');
    return;
  }

  console.log(`🔧 Processing ${moduleFiles.length} module(s) with Rollup...`);

  for (const moduleFile of moduleFiles) {
    try {
      const bundle = await rollup({
        input: moduleFile.input,
        plugins: [
          nodeResolve(),
          rollupBabel({
            babelHelpers: 'bundled',
            presets: ['@babel/preset-env'],
            exclude: 'node_modules/**',
          }),
        ],
      });

      await bundle.write({
        file: moduleFile.output,
        format: 'iife',
        sourcemap: true,
      });

      await bundle.close();
    } catch (error) {
      console.error(`❌ Error processing ${moduleFile.moduleName}:`, error.message);
    }
  }

  gulpNotify({
    message: '✅ Module JavaScript processed successfully',
    onLast: true,
  });
});

/**
 * Minify module JavaScript files
 * Only minifies module.js files (not __*.js source files)
 */
gulp.task('modules:js:min', function (done) {
  const modulesPath = 'modules';
  if (!fs.existsSync(modulesPath)) {
    console.log('⚠️  No modules directory found');
    done();
    return;
  }

  return gulp
    .src(
      [
        'modules/*/assets/js/module.js',
        'pro/modules/*/assets/js/module.js',
        '!modules/*/assets/js/**/*.min.js',
        '!pro/modules/*/assets/js/**/*.min.js',
      ],
      { base: '.', allowEmpty: true }
    )
    .pipe(gulpPlumber({ errorHandler: errorHandler }))
    .pipe(
      terser({
        compress: {
          drop_console: false,
        },
      })
    )
    .pipe(rename({ suffix: '.min' }))
    .pipe(gulp.dest('.'))
    .pipe(
      gulpNotify({
        message: '✅ Module JavaScript minified successfully',
        onLast: true,
      })
    );
});

/**
 * Combine module CSS by preset (modules-inherit.css, modules-standard.css, etc.)
 * This task creates separate combined files for each style preset
 * Presets are defined in package.json -> stylePresets array
 */

// Get style presets from package.json
const stylePresets = packageJson.stylePresets || ['standard', 'minimal', 'outline', 'flat', 'sharp', 'embedded'];

// Dynamically create combine tasks for each preset
stylePresets.forEach(preset => {
  gulp.task(`modules:css:combine:${preset}`, function () {
    return gulp
      .src([`modules/*/assets/css/module-${preset}.css`, `pro/modules/*/assets/css/module-${preset}.css`], {
        allowEmpty: true,
      })
      .pipe(gulpPlumber({ errorHandler: errorHandler }))
      .pipe(sourcemaps.init({ loadMaps: true }))
      .pipe(concat(`modules-${preset}.css`))
      .pipe(sourcemaps.write('.'))
      .pipe(gulp.dest('assets/dist/css'));
  });

  gulp.task(`modules:css:combine:min:${preset}`, function () {
    return gulp
      .src(`assets/dist/css/modules-${preset}.css`, { allowEmpty: true })
      .pipe(gulpPlumber({ errorHandler: errorHandler }))
      .pipe(postcss([cssnano({ preset: 'default' })]))
      .pipe(rename({ suffix: '.min' }))
      .pipe(gulp.dest('assets/dist/css'));
  });
});

// Create parallel tasks for all presets
const combineTasks = stylePresets.map(preset => `modules:css:combine:${preset}`);
const combineMinTasks = stylePresets.map(preset => `modules:css:combine:min:${preset}`);

gulp.task(
  'modules:css:combine',
  gulp.parallel(...combineTasks, function (done) {
    gulpNotify({
      message: `✅ Module CSS combined by preset successfully (${stylePresets.join(', ')})`,
      onLast: true,
    });
    done();
  })
);

gulp.task(
  'modules:css:combine:min',
  gulp.parallel(...combineMinTasks, function (done) {
    gulpNotify({
      message: `✅ Combined module CSS minified successfully (${stylePresets.join(', ')})`,
      onLast: true,
    });
    done();
  })
);

/**
 * Combine all module-structure.css into single modules-structure.css
 */
gulp.task('modules:css:combine:structure', function () {
  return gulp
    .src(['modules/*/assets/css/module-structure.css', 'pro/modules/*/assets/css/module-structure.css'], {
      allowEmpty: true,
    })
    .pipe(gulpPlumber({ errorHandler: errorHandler }))
    .pipe(sourcemaps.init({ loadMaps: true }))
    .pipe(concat('modules-structure.css'))
    .pipe(sourcemaps.write('.'))
    .pipe(gulp.dest('assets/dist/css'))
    .pipe(
      gulpNotify({
        message: '✅ Module structure CSS combined successfully',
        onLast: true,
      })
    );
});

/**
 * Minify combined modules-structure.css
 */
gulp.task('modules:css:combine:structure:min', function () {
  return gulp
    .src('assets/dist/css/modules-structure.css', { allowEmpty: true })
    .pipe(gulpPlumber({ errorHandler: errorHandler }))
    .pipe(postcss([cssnano({ preset: 'default' })]))
    .pipe(rename({ suffix: '.min' }))
    .pipe(gulp.dest('assets/dist/css'))
    .pipe(
      gulpNotify({
        message: '✅ Combined module structure CSS minified successfully',
        onLast: true,
      })
    );
});

/**
 * Combine all module JavaScript into a single file
 */
gulp.task('modules:js:combine', function () {
  return gulp
    .src(
      [
        'modules/*/assets/js/module.js',
        'pro/modules/*/assets/js/module.js',
        '!modules/*/assets/js/*.min.js',
        '!pro/modules/*/assets/js/*.min.js',
      ],
      { allowEmpty: true }
    )
    .pipe(gulpPlumber({ errorHandler: errorHandler }))
    .pipe(sourcemaps.init({ loadMaps: true }))
    .pipe(concat('modules.js'))
    .pipe(sourcemaps.write('.'))
    .pipe(gulp.dest('assets/dist/js'))
    .pipe(
      gulpNotify({
        message: '✅ Module JavaScript combined successfully',
        onLast: true,
      })
    );
});

/**
 * Minify combined module JavaScript
 */
gulp.task('modules:js:combine:min', function () {
  return gulp
    .src('assets/dist/js/modules.js')
    .pipe(gulpPlumber({ errorHandler: errorHandler }))
    .pipe(
      terser({
        compress: {
          drop_console: false,
        },
      })
    )
    .pipe(rename({ suffix: '.min' }))
    .pipe(gulp.dest('assets/dist/js'))
    .pipe(
      gulpNotify({
        message: '✅ Combined module JavaScript minified successfully',
        onLast: true,
      })
    );
});

/**
 * Build all module assets
 */
gulp.task('modules:css', gulp.series('modules:scss', 'modules:scss:min'));
gulp.task(
  'modules:build',
  gulp.series(
    'modules:css',
    'modules:js',
    'modules:js:min',
    'modules:css:combine',
    'modules:css:combine:min',
    'modules:css:combine:structure',
    'modules:css:combine:structure:min',
    'modules:js:combine',
    'modules:js:combine:min'
  )
);

// =============================================================================
// JAVASCRIPT PROCESSING
// =============================================================================

/**
 * Process JavaScript files (excluding telemetry which is already built)
 */
gulp.task('js', function () {
  return gulp
    .src(['assets/src/js/**/*.js', '!assets/src/js/scss/**'])
    .pipe(gulpPlumber({ errorHandler: errorHandler }))
    .pipe(sourcemaps.init())
    .pipe(
      babel({
        presets: ['@babel/preset-env'],
      })
    )
    .pipe(sourcemaps.write('.'))
    .pipe(gulp.dest('assets/dist/js'))
    .pipe(
      gulpNotify({
        message: '✅ JavaScript processed successfully',
        onLast: true,
      })
    );
});

/**
 * Minify JavaScript files
 */
gulp.task('js:min', function (done) {
  // Check if dist/js directory exists and has files
  const distJsPath = 'assets/dist/js';
  if (!fs.existsSync(distJsPath)) {
    console.log('⚠️  No JavaScript files to minify (dist/js does not exist)');
    done();
    return;
  }

  const files = fs.readdirSync(distJsPath);
  const jsFiles = files.filter(f => f.endsWith('.js') && !f.endsWith('.min.js'));

  if (jsFiles.length === 0) {
    console.log('⚠️  No JavaScript files to minify');
    done();
    return;
  }

  return gulp
    .src(['assets/dist/js/**/*.js', '!assets/dist/js/**/*.min.js'])
    .pipe(gulpPlumber({ errorHandler: errorHandler }))
    .pipe(
      terser({
        compress: {
          drop_console: false, // Keep console logs for debugging
        },
      })
    )
    .pipe(rename({ suffix: '.min' }))
    .pipe(gulp.dest('assets/dist/js'))
    .pipe(
      gulpNotify({
        message: '✅ JavaScript minified successfully',
        onLast: true,
      })
    );
});

// =============================================================================
// GOOGLE FONTS
// =============================================================================

/**
 * Fetch Google Fonts list from API
 */
gulp.task('google_fonts', function (callback) {
  const URL =
    'https://www.googleapis.com/webfonts/v1/webfonts?fields=items(category%2Cfamily%2Cvariants)&key=AIzaSyALeRCS2EhY8gcLgvTbNU7kx8qwlT3KuOM';
  const outputDir = 'assets';
  const outputFile = `${outputDir}/webfonts.json`;

  // Ensure assets directory exists
  if (!fs.existsSync(outputDir)) {
    fs.mkdirSync(outputDir, { recursive: true });
  }

  https
    .get(URL, res => {
      if (res.statusCode < 200 || res.statusCode > 299) {
        callback(new Error('Failed to load Google Fonts list, status code: ' + res.statusCode));
        return;
      }

      let rawData = '';

      res.setEncoding('utf8');
      res.on('data', chunk => (rawData += chunk));
      res.on('end', function () {
        try {
          const list = JSON.parse(rawData);

          fs.writeFileSync(outputFile, JSON.stringify(list, null, 2));

          console.log('✅ Google Fonts list saved to ' + outputFile);
          console.log(`   Total fonts: ${list.items?.length || 0}`);

          callback();
        } catch (e) {
          callback(new Error(e.message));
        }
      });
    })
    .on('error', err => {
      callback(err);
    });
});

// =============================================================================
// TRANSLATION
// =============================================================================

/**
 * Generate .pot file for translations.
 *
 * Strategy:
 * 1. PHP strings: extracted via wp i18n make-pot (PHP files only)
 * 2. JS/TSX strings: extracted via @wordpress/babel-plugin-makepot during
 *    `npm run build` into languages/supercharger-js.pot
 * 3. Both POT files are merged via --merge flag on make-pot into the final POT
 */
gulp.task('translate', function (done) {
  const phpPot = `languages/${packageJson.translationFile}`;
  const jsPot = 'languages/supercharger-js.pot';

  const jsMergeFlag = fs.existsSync(jsPot) ? `--merge=${jsPot}` : '';

  if (!fs.existsSync(jsPot)) {
    console.log('No JS POT file found (run npm run build first). Using PHP strings only.');
  }

  const phpCmd = [
    'wp i18n make-pot .',
    phpPot,
    '--exclude=node_modules,vendor,app,tests',
    '--include=**/*.php',
    jsMergeFlag,
    `--package-name="${packageJson.packageName}"`,
    `--domain=${packageJson.textDomain}`,
  ]
    .filter(Boolean)
    .join(' ');

  exec(phpCmd, (err, stdout, stderr) => {
    if (stdout) console.log(stdout);
    if (stderr) console.warn(stderr);
    if (err) {
      done(err);
      return;
    }

    // Clean up intermediate JS POT after successful merge
    if (fs.existsSync(jsPot)) {
      fs.unlinkSync(jsPot);
    }

    gulpNotify({ message: 'Translation file generated successfully', onLast: true });
    done();
  });
});

// =============================================================================
// BUILD TASKS
// =============================================================================

/**
 * Build all frontend assets (global + modules)
 */
gulp.task('build', gulp.series('css', 'modules:build', 'js', 'js:min'));

/**
 * Watch for changes (global + modules)
 */
gulp.task('watch', function () {
  gulp.watch('assets/src/scss/**/*.scss', gulp.series('css'));
  gulp.watch('assets/src/js/**/*.js', gulp.series('js', 'js:min'));
  gulp.watch(
    ['modules/*/assets/scss/**/*.scss', 'pro/modules/*/assets/scss/**/*.scss'],
    gulp.series(
      'modules:css',
      'modules:css:combine',
      'modules:css:combine:min',
      'modules:css:combine:structure',
      'modules:css:combine:structure:min'
    )
  );
  gulp.watch(
    [
      'modules/*/assets/js/__*.js',
      'modules/*/assets/js/module.src.js',
      'pro/modules/*/assets/js/__*.js',
      'pro/modules/*/assets/js/module.src.js',
    ],
    gulp.series('modules:js', 'modules:js:min', 'modules:js:combine', 'modules:js:combine:min')
  );
});

// =============================================================================
// DEFAULT TASK
// =============================================================================

gulp.task('default', gulp.series('build'));
