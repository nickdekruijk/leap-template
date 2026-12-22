<?php

namespace NickDeKruijk\LeapTemplate\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\InputOption;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

class TemplateCommand extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command. The negatable --tags and
     * --multilingual options are added in configure() (the signature parser has no
     * VALUE_NEGATABLE).
     *
     * @var string
     */
    protected $signature = 'leap:template
        {--diff : Show how this project\'s template files differ from the current stubs without changing anything}
        {--fresh : Complete install with no prompts (implies --force; content = --models or News,Event; language = --locales or nl only)}
        {--force : Skip the production confirmation}
        {--models= : Comma list of content types to generate, e.g. News,Event,Project or Story:generic (default News,Event)}
        {--locales= : Comma list of locale codes, e.g. nl,en (default: nl only)}
        {--email= : Username for the admin user, e.g. you@example.com (implies yes to the admin user question, default test@example.com)}
        {--no-install : Do not run "composer require" for the packages the template needs; print the command instead}';

    /**
     * Whether this run left behind a user that can open the admin panel — decides
     * whether the closing summary still asks for one.
     */
    protected bool $adminUserCreated = false;

    /**
     * The locale codes this run settled on, first = default. Filled by configureLocales(),
     * so any step after it works on the languages actually chosen rather than asking again.
     *
     * @var array<int, string>
     */
    protected array $locales = [];

    /**
     * The locale codes offered in the language picker, code => display name.
     *
     * @var array<string, string>
     */
    protected array $localeNames = [
        'nl' => 'Nederlands',
        'en' => 'English',
        'de' => 'Deutsch',
        'fr' => 'Français',
        'es' => 'Español',
        'it' => 'Italiano',
        'pt' => 'Português',
        'pl' => 'Polski',
    ];

    protected function configure(): void
    {
        parent::configure();

        $this->getDefinition()->addOption(new InputOption('tags', null, InputOption::VALUE_NEGATABLE, 'Include the shared Tag filter, with or without content types', null));
        $this->getDefinition()->addOption(new InputOption('multilingual', null, InputOption::VALUE_NEGATABLE, 'Enable multiple languages', null));
    }

    /**
     * Answer a prompt from the flags when it has a dedicated (negatable) option, else
     * yes under --fresh, else ask. Precedence: explicit --key/--no-key > --fresh >
     * interactive default.
     *
     * @param  string  $hint  One line under the question: what it is for, or what saying
     *                        no costs. Nobody installing this for the first time knows,
     *                        so it is required — a prompt without one is the bug.
     */
    protected function confirmStep(string $key, string $question, bool $default, string $hint): bool
    {
        if ($this->getDefinition()->hasOption($key) && ($opt = $this->option($key)) !== null) {
            return (bool) $opt;
        }
        if ($this->option('fresh')) {
            return true;
        }

        return confirm($question, $default, hint: $hint);
    }

    /**
     * A prompt with no dedicated flag: yes under --fresh, else ask.
     *
     * @param  string  $hint  See confirmStep().
     */
    protected function auto(string $question, bool $default, string $hint): bool
    {
        return $this->option('fresh') ? true : confirm($question, $default, hint: $hint);
    }

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Install a basic template replacing the default Laravel welcome template';

    /**
     * Copy a set of files that only work together, as one decision.
     *
     * Asking per file implies a choice that does not exist: a PageController without the
     * Page model, or a Leap module without the sections concern it builds on, is not a
     * smaller install — it is a broken one. So while none of them are there, this is one
     * question.
     *
     * A file that is already there is a different matter: what is at stake is your copy,
     * not what the file does, and you may well have edited one and not the others. Those
     * are asked per file, the way copyDir already handles a changed view.
     *
     * @param  string  $description  The set, as shown in the confirmation
     * @param  string  $hint  One line on what the set is for
     * @param  array<int, string>  $files  Paths relative to stubs/template, each with its
     *                                     own description for the per-file overwrite prompt
     * @param  bool  $ask  False when the decision has already been taken — the tag filter
     *                     is chosen once, and asking again for the model, the module, the
     *                     factory and the two migrations it is made of is the same question
     *                     five more times. Files you already changed are still asked about.
     */
    public function copyGroup(string $description, string $hint, array $files, bool $ask = true): void
    {
        $missing = array_filter(
            $files,
            fn (string $file): bool => ! file_exists(base_path($file)),
            ARRAY_FILTER_USE_KEY
        );

        if ($missing !== [] && (! $ask || $this->auto("Copy $description?", true, $hint))) {
            foreach (array_keys($missing) as $file) {
                $this->copyFile($file);
            }
        } elseif ($missing !== []) {
            $this->info('Skipping '.$description);
        }

        // Whatever was already there, one prompt each — but only when it actually differs.
        foreach ($files as $file => $fileDescription) {
            if (! isset($missing[$file])) {
                $this->copyOrReplace($file, $fileDescription, $hint);
            }
        }
    }

    /**
     * Copy one stub over its project file, creating the directory when missing.
     *
     * Split out of copyOrReplace so copyGroup can copy without asking a second time.
     */
    protected function copyFile(string $file): void
    {
        $target = base_path($file);

        if (! is_dir($directory = dirname($target)) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            $this->error('Could not create '.$directory.', skipping '.$file);

            return;
        }

        if (! copy(__DIR__.'/../../stubs/template/'.$file, $target)) {
            $this->error('Could not copy '.$file);

            return;
        }

        $this->info('Copied '.$file);
    }

    /**
     * Copy or replace a file from the stubs/template folder after confirmation, asks to overwrite if it exists and sha1 hashes differ
     *
     * The destination directory is created when it is missing, silently and only once
     * the copy is actually going ahead, so a directory never appears for a file that was
     * skipped. Asking separately would be two questions for one decision, and answering
     * no to the directory while saying yes to the file would leave copy() failing.
     *
     * @param  string  $file  The file including path relative to the stubs/template folder
     * @param  string  $description  The description of the file to show in confirmation
     * @param  string  $hint  One line on what the file is for, shown under the question
     * @return void
     */
    public function copyOrReplace(string $file, string $description, string $hint)
    {
        $exists = file_exists(base_path($file));

        // Skip if file exists and sha1 hashes match
        if ($exists && sha1_file(__DIR__.'/../../stubs/template/'.$file) == sha1_file(base_path($file))) {
            return;
        }

        // An existing file is a different question: it is your copy that is at stake, not
        // what the file does, so the hint says that instead.
        $overwriteHint = 'Your copy differs from the template. Overwriting loses any edits you made to it.';

        if ($this->auto(
            $exists ? ucfirst("$description already exists, do you want to overwrite it?") : "Copy $description?",
            ! $exists,
            $exists ? $overwriteHint : $hint,
        )) {
            $this->copyFile($file);
        } else {
            $this->info('Skipping '.$file);
        }
    }

    /**
     * Copy a directory file by file. A new file is copied silently (a fresh install
     * should not interrogate every view); an identical existing file is skipped; a
     * changed existing file asks before overwriting (default no, so a re-install keeps
     * your edits to css/views/js). Under --fresh every changed file is overwritten too.
     */
    public function copyDir(string $directory, string $description)
    {
        $stubBase = __DIR__.'/../../stubs/template/';
        $filesystem = new Filesystem;

        foreach ($filesystem->allFiles($stubBase.$directory) as $file) {
            $relative = $directory.'/'.$file->getRelativePathname();
            $stub = $stubBase.$relative;
            $target = base_path($relative);

            if (file_exists($target)) {
                // Identical — nothing to do
                if (sha1_file($stub) === sha1_file($target)) {
                    continue;
                }
                // Changed — do not clobber a local edit without asking
                if (! $this->auto(
                    "Overwrite changed $relative?",
                    false,
                    'Your copy differs from the template. Overwriting loses any edits you made to it.',
                )) {
                    continue;
                }
            }

            if (! is_dir($dir = dirname($target))) {
                mkdir($dir, 0755, true);
            }
            copy($stub, $target);
            $this->info('Copied '.$relative);
        }
    }

    /**
     * Offer to delete a leftover Laravel scaffolding file that the template
     * replaces. Always prompts (defaulting to Yes) rather than matching against
     * hardcoded sha1 hashes, so it keeps working across Laravel releases without
     * maintenance. The file is git-tracked in a fresh project, so an accidental
     * delete is recoverable.
     *
     * @param  string  $file  The file including path relative to base path
     * @param  string|null  $hint  Why this one has to go, when "the template does not use
     *                             it" is not the whole story
     * @return void
     */
    public function deleteFile(string $file, ?string $hint = null)
    {
        if (file_exists(base_path($file)) && $this->auto(
            "Delete $file? (Laravel default, replaced by the template)",
            true,
            $hint ?? 'The template does not use it. It is in git in a fresh project, so you can get it back.',
        )) {
            unlink(base_path($file));
            $this->info('Deleted '.$file);
        }
    }

    /**
     * Hand / over to the page tree: Laravel's welcome page out, the catch-all in.
     *
     * One decision, because either half alone is broken. Drop the welcome route without
     * adding the catch-all and / is a 404. Add the catch-all without dropping it and the
     * welcome page shadows the homepage, since / is the page whose slug is /, not a static
     * view. And deleting welcome.blade.php while its route survives leaves / throwing
     * "View [welcome] not found" — three ways to answer, one that works.
     *
     * Defaults to yes: none of it survives installing the template anyway.
     */
    protected function serveFromThePageTree(): void
    {
        // Match the welcome route tolerantly: any Route::get('/', …) closure that returns
        // view('welcome'). A byte-exact match on the default block would miss a reformatted
        // or one-line version (Pint, an arrow fn, different indent) and leave it in place
        // while the catch-all is added anyway, so / would silently keep the welcome view.
        //
        // The tail is spelled out rather than left to a lazy .*?; — in the default block
        // the very next character after view('welcome') is already a ;, so a lazy match
        // ended there and left the closure's own }); behind as an orphan, which is a parse
        // error on a file the installer had just written. It covers both the closure form
        // (…view('welcome');\n});), the arrow fn (…view('welcome'));) and a chained
        // ->name('home') after either.
        $welcomePattern = "#Route::get\(\s*'/'.*?view\('welcome'\)\s*;?\s*\}?\s*\)(?:\s*->[^;]*)?\s*;\n?#s";
        $catchAll = "Route::get('{any}', [PageController::class, 'route'])->where('any', '(.*)');\n";
        $routes = base_path('routes/web.php');

        $hasWelcomeRoute = file_exists($routes) && preg_match($welcomePattern, (string) file_get_contents($routes));
        $hasWelcomeView = file_exists($view = base_path('resources/views/welcome.blade.php'));
        $needsCatchAll = ! $this->routeExists("PageController::class, 'route'");

        if (! $hasWelcomeRoute && ! $hasWelcomeView && ! $needsCatchAll) {
            return;
        }

        if (! $this->auto(
            'Serve / from the page tree?',
            true,
            "Adds the catch-all that serves every page, and removes Laravel's welcome page. Without both, / is either a 404 or the welcome view.",
        )) {
            $this->info("Skipping the routes: / stays Laravel's welcome page");

            return;
        }

        if ($hasWelcomeRoute) {
            $this->updateFile($routes, fn (string $file): string => preg_replace($welcomePattern, '', $file));
            $this->info('Removed the welcome route from routes/web.php');
        }

        if ($hasWelcomeView) {
            unlink($view);
            $this->info('Deleted '.$view);
        }

        // Last, so anything added after it — the sitemap above — is matched first.
        if ($needsCatchAll) {
            $this->importPageController();
            $this->updateFile($routes, fn (string $file): string => $file.$catchAll);
            $this->info('Added the PageController route to routes/web.php');
        }
    }

    /**
     * Update the contents of a file with the logic of a given callback
     *
     * A .php file is parsed before it is written: every patch here is a regex or a string
     * replacement on source code, and one that matches slightly wrong leaves the project
     * unable to boot at all — routes/web.php with an unbalanced brace takes down artisan
     * along with the site. Cheaper to refuse the write and say so than to hand back an app
     * that no longer parses.
     *
     * @param  string  $file  The file to update
     * @param  callable  $callback  The callback function to run
     * @return bool Whether the new contents were written
     */
    public function updateFile(string $file, callable $callback): bool
    {
        $originalFileContents = file_get_contents($file);
        $newFileContents = $callback($originalFileContents);

        if (str_ends_with($file, '.php') && ! $this->isValidPhp($newFileContents)) {
            $this->error('Patching '.$file.' would have left invalid PHP behind, so it was left untouched. Please report this.');

            return false;
        }

        file_put_contents($file, $newFileContents);

        return true;
    }

    /**
     * Does this string parse as PHP? Tokenized in-process rather than shelled out to
     * `php -l`, so it costs nothing and works wherever the installer runs.
     */
    protected function isValidPhp(string $code): bool
    {
        try {
            token_get_all($code, TOKEN_PARSE);

            return true;
        } catch (\ParseError) {
            return false;
        }
    }

    /**
     * Link public/storage, so uploaded media resolves.
     *
     * Leap stores media on the `public` disk (storage/app/public) and the template
     * serves it from /storage — both the originals and, through them, every resized
     * copy. Without the link nothing an editor uploads renders, and the failure is
     * opaque: the file is plainly there on disk, and leap reports the original as
     * missing. Mentioning it in the closing notes was not enough.
     */
    protected function linkStorage(): void
    {
        if (file_exists(public_path('storage'))) {
            return;
        }

        if ($this->auto(
            'Link public/storage to storage/app/public?',
            true,
            'Uploads are served from /storage. Without the link no image an editor uploads resolves.',
        )) {
            $this->call('storage:link');
        }
    }

    /**
     * Keep generated assets out of version control.
     *
     * minify writes public/css/builds and public/js/builds on request from the
     * sources under resources/; leap writes a resized copy of every image at every
     * width under leap.images.route. All of it is derived, all of it regenerates on
     * request, and committing it means every branch carries rebuilt artifacts that
     * conflict on merge — while a stale copy can mask a broken source.
     */
    protected function ignoreCompiledAssets(): void
    {
        $file = base_path('.gitignore');
        $missing = $this->missingGitignoreRules();

        if (! $missing || ! file_exists($file)) {
            return;
        }

        $contents = file_get_contents($file);
        file_put_contents($file, rtrim($contents, "\n")."\n".implode("\n", $missing)."\n");
        $this->info('Added '.implode(' and ', $missing).' to .gitignore (compiled on request, not source)');
    }

    /**
     * The rules ignoreCompiledAssets() would add: the ones not in .gitignore yet. Empty
     * when they are all there, and when there is no .gitignore at all — a project without
     * one is not being told what is missing from it.
     *
     * Separate from the step above because --diff reports what it would do without doing
     * it.
     *
     * @return array<int, string>
     */
    protected function missingGitignoreRules(): array
    {
        $file = base_path('.gitignore');
        if (! file_exists($file)) {
            return [];
        }

        // Read the route from the config file on disk, not from config(): the install
        // publishes config/leap.php during this same run, and the booted config still
        // holds whatever was loaded at startup. Ignoring the wrong directory means the
        // resized copies land in git and nobody notices.
        $route = 'img';
        $config = base_path('config/leap.php');
        if (file_exists($config)) {
            $route = (include $config)['images']['route'] ?? $route;
        }

        $contents = file_get_contents($file);

        return array_values(array_filter(
            ['/public/css/builds', '/public/js/builds', '/public/'.trim($route, '/')],
            fn (string $rule): bool => ! preg_match('#^\s*'.preg_quote($rule, '#').'/?\s*$#m', $contents),
        ));
    }

    /**
     * Is this route already in routes/web.php?
     *
     * Matched on the controller reference rather than the whole line, so it also
     * recognises the fully qualified form this command used to write. Otherwise a
     * project that re-runs the installer would be told the route is missing and end up
     * with it twice.
     */
    protected function routeExists(string $needle): bool
    {
        $file = base_path('routes/web.php');

        // No routes file at all counts as "not there": --diff asks this of any project it
        // is pointed at, and the installer only ever asks inside a Laravel app.
        return file_exists($file) && str_contains((string) file_get_contents($file), $needle);
    }

    /**
     * Import PageController in routes/web.php, so the routes below can name it plainly.
     *
     * Writing it fully qualified inline is what the command used to do, and Pint rejects
     * it (fully_qualified_strict_types) — which left every scaffolded project failing its
     * own style check on a file it never wrote.
     */
    protected function importPageController(): void
    {
        $import = "use App\Http\Controllers\PageController;\n";

        if ($this->routeExists($import)) {
            return;
        }

        $this->updateFile(base_path('routes/web.php'), function (string $file) use ($import): string {
            // After the opening tag, ahead of any other import, and let Pint sort them
            return preg_replace('/^<\?php\s*\n/', "<?php\n\n".$import, $file, 1);
        });
    }

    /**
     * The template files copied by this command, as paths relative to the project
     * root (and to the stubs/template folder). Individual files plus everything in
     * the copied directories. Used by both the installer and --diff.
     *
     * @return array<int, string>
     */
    protected function templateFiles(): array
    {
        $files = [
            'app/Http/Controllers/PageController.php',
            'app/Contracts/Content.php',
            'app/Providers/HeadServiceProvider.php',
            'database/migrations/2025_01_03_094203_create_pages_table.php',
            'database/seeders/PageSeeder.php',
            'app/Models/Page.php',
            'app/Leap/Page.php',
            'app/Leap/Concerns/ContentSections.php',
            'app/Livewire/Search.php',
            'app/Support/SiteSearch.php',
            'public/css/tinymce.css',
            'phpstan.neon',
            'tests/Concerns/ReadsTheSiteLanguage.php',
            'tests/Concerns/ResolvesContentPaths.php',
            'tests/Feature/BreadcrumbTest.php',
            'tests/Feature/PageRoutingTest.php',
            'tests/Feature/SectionAttributeTest.php',
            'tests/Feature/HasSlugTest.php',
            'tests/Feature/ItemsSectionTest.php',
            'tests/Feature/MultilingualTest.php',
            'tests/Feature/PreviewTest.php',
            'tests/Feature/SearchTest.php',
            'tests/Feature/SearchPageTest.php',
            'tests/Feature/SeoTest.php',
            'tests/Feature/SectionRenderTest.php',
        ];

        $stubBase = __DIR__.'/../../stubs/template';
        $filesystem = new Filesystem;
        foreach (['resources/css', 'resources/views', 'resources/js'] as $directory) {
            if (! is_dir($stubBase.'/'.$directory)) {
                continue;
            }
            foreach ($filesystem->allFiles($stubBase.'/'.$directory) as $file) {
                $files[] = $directory.'/'.$file->getRelativePathname();
            }
        }

        // Translations and the tag filter are per site: a --no-tags project was never
        // meant to have a Tag model, and only the languages it chose were ever copied.
        // A file it does not have is not drift, so listing them all would report phantom
        // "new" files for things it deliberately left out.
        $conditional = [
            'app/Traits/HasTags.php',
            'app/Models/Tag.php',
            'app/Leap/Tag.php',
            'database/factories/TagFactory.php',
            'database/migrations/2025_01_03_094210_create_tags_table.php',
            'database/migrations/2025_01_03_094211_create_taggables_table.php',
        ];

        foreach ($filesystem->glob($stubBase.'/lang/*.json') as $file) {
            $conditional[] = 'lang/'.basename($file);
        }

        foreach ($conditional as $relative) {
            if (file_exists(base_path($relative))) {
                $files[] = $relative;
            }
        }

        return $files;
    }

    /**
     * Report how this project stands next to the current template, without changing
     * anything: which files drifted, which strings and columns an upgrade added, and
     * which install steps are not (or no longer) in place.
     *
     * The files are only half the story. A release that adds a column or a translation
     * key touches nothing a sha1 can see — the project's own database and lang file are
     * simply behind, and the failure shows up as an admin that will not save or a Dutch
     * page in English. Those are the two upgrades this reports on top of the diff.
     *
     * Reads only, and always returns 0: a report is not a check, and something has to be
     * safe to run in a project that is deliberately customised.
     */
    public function showDiff(): int
    {
        $stubBase = realpath(__DIR__.'/../../stubs/template');
        $changed = $new = $unchanged = [];
        $issues = 0;
        $diffBinaryMissing = false;

        foreach ($this->templateFiles() as $relative) {
            $project = base_path($relative);

            if (! file_exists($project)) {
                $new[] = $relative;
            } elseif (sha1_file($stubBase.'/'.$relative) === sha1_file($project)) {
                $unchanged[] = $relative;
            } else {
                $changed[] = $relative;
            }
        }

        foreach ($changed as $relative) {
            // Recomputed per file: the loop above leaves its own $project behind, and
            // reusing that compared every file against whichever one it happened to end on.
            $project = base_path($relative);

            $this->newLine();
            $this->line('<fg=yellow>changed:</> '.$relative);

            // A translation file is not a copy of the stub and is not meant to become one:
            // the site has its own strings, and `lang:add` merges Laravel's whole
            // vocabulary into it. Only one direction is drift — a key the template added
            // that this project never got — so that is all this reports. A unified diff
            // here is hundreds of lines of the project's own translations.
            if (str_starts_with($relative, 'lang/') && str_ends_with($relative, '.json')) {
                $issues += $this->reportMissingTranslationKeys($stubBase.'/'.$relative, $project);

                continue;
            }

            $output = [];
            exec('diff -u '.escapeshellarg($project).' '.escapeshellarg($stubBase.'/'.$relative).' 2>/dev/null', $output);

            if (! $output) {
                $diffBinaryMissing = true;
            }

            foreach ($output as $line) {
                if (str_starts_with($line, '+')) {
                    $this->line('<fg=green>'.$line.'</>');
                } elseif (str_starts_with($line, '-')) {
                    $this->line('<fg=red>'.$line.'</>');
                } else {
                    $this->line($line);
                }
            }
        }

        if ($diffBinaryMissing) {
            $this->newLine();
            $this->line('  (no line-by-line diff: the `diff` binary is not on this PATH)');
        }

        if ($new) {
            $this->newLine();
        }
        foreach ($new as $relative) {
            $this->line('<fg=blue>new:</>     '.$relative.' (not in this project yet)');
        }

        $issues += $this->reportMissingColumns($stubBase);
        $issues += $this->reportInstallSteps();

        $this->newLine();
        $this->info(count($changed).' changed, '.count($new).' new, '.count($unchanged).' unchanged, '.$issues.' to fix.');

        return 0;
    }

    /**
     * List the keys the stub translation has and the project's copy does not, with the
     * stub's translation, so adopting one is copy and paste. Returns how many there are.
     */
    protected function reportMissingTranslationKeys(string $stub, string $project): int
    {
        $stubKeys = json_decode((string) file_get_contents($stub), true);
        $projectKeys = json_decode((string) file_get_contents($project), true);

        // Not JSON we can read: fall back to saying nothing rather than guessing.
        if (! is_array($stubKeys) || ! is_array($projectKeys)) {
            $this->line('  (not valid JSON — compare it by hand)');

            return 0;
        }

        $missing = array_diff_key($stubKeys, $projectKeys);

        if (! $missing) {
            $this->line('  all '.count($stubKeys).' template strings are there (the rest is yours)');

            return 0;
        }

        $this->line('  <fg=red>'.count($missing).' of '.count($stubKeys).' template strings missing:</>');
        foreach ($missing as $key => $translation) {
            $this->line('    '.json_encode([$key => $translation], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return count($missing);
    }

    /**
     * Report columns the stub migrations declare and the project's tables do not have.
     *
     * A create-table migration only runs on a fresh install, so every column a release
     * adds is invisible to an existing project until its admin refuses to save. Reading
     * the stub rather than listing known columns means the next one is caught too.
     *
     * Implicit columns — id(), timestamps(), softDeletes() — are left out: they are not
     * what drifts, and matching them would take a Blueprint rather than a regex.
     */
    protected function reportMissingColumns(string $stubBase): int
    {
        $reported = 0;

        foreach ($this->templateFiles() as $relative) {
            if (! str_starts_with($relative, 'database/migrations/')) {
                continue;
            }

            $stub = (string) file_get_contents($stubBase.'/'.$relative);

            if (! preg_match("/Schema::create\('([a-z0-9_]+)'/", $stub, $table)) {
                continue;
            }

            // No table is not drift but an unanswered question: a project that never
            // migrated, or a --diff run without a database behind it.
            if (! $this->tableExists($table[1])) {
                continue;
            }

            $expected = $this->expectedColumns($stub);
            $missing = array_diff(array_keys($expected), Schema::getColumnListing($table[1]));

            foreach ($missing as $column) {
                if ($reported === 0) {
                    $this->newLine();
                    $this->line('<fg=yellow>schema:</>');
                }
                $reported++;

                $this->line('  <fg=red>'.$table[1].' has no '.$column.' column</> — added by a later template release');
                // The stub's own line, so the migration that adds it can be copied out.
                $this->line('    '.$expected[$column]);
                $this->line('    php artisan make:migration add_'.$column.'_to_'.$table[1].'_table');
            }
        }

        return $reported;
    }

    /**
     * The columns a create-table migration declares, as column => the line that declares
     * it. Line by line, so the declaration comes along for free and can be printed next
     * to a column that is missing.
     *
     * A method whose first argument is not a column of that name is either expanded
     * (morphs('taggable') is taggable_type + taggable_id) or dropped (an index is not a
     * column). Everything else — boolean, json, foreignId, foreignIdFor(Model::class,
     * 'parent') — names its column first, which is what the pattern reads.
     *
     * @return array<string, string>
     */
    protected function expectedColumns(string $stub): array
    {
        $columns = [];

        foreach (explode("\n", $stub) as $line) {
            if (! preg_match("/\\\$table->(\w+)\(\s*(?:[A-Za-z0-9_\\\\]+::class,\s*)?'([a-z0-9_]+)'/", $line, $call)) {
                continue;
            }

            [, $method, $name] = $call;

            if (in_array($method, ['index', 'unique', 'primary', 'fullText', 'spatialIndex', 'foreign', 'rename', 'comment'], true)) {
                continue;
            }

            $names = str_ends_with(strtolower($method), 'morphs') ? [$name.'_type', $name.'_id'] : [$name];

            foreach ($names as $column) {
                $columns[$column] = trim($line);
            }
        }

        return $columns;
    }

    /**
     * Check the steps the installer takes that leave no trace in a template file: the
     * routes, the storage link, the .gitignore rules, the seeder and the User model.
     * Each of them can be absent in a project whose files are perfectly up to date —
     * a step that was skipped once, or undone later — and each one fails quietly.
     *
     * A step that does not apply (no config/leap.php, no DatabaseSeeder) is left out
     * rather than reported as wrong.
     */
    protected function reportInstallSteps(): int
    {
        $checks = [
            ['the catch-all route', $this->routeExists("PageController::class, 'route'"), 'without it / is a 404'],
            ['the sitemap route', $this->routeExists("PageController::class, 'sitemap'"), '/sitemap.xml is not served'],
            ['public/storage', file_exists(public_path('storage')), 'php artisan storage:link — no uploaded image resolves'],
        ];

        // Leap owns /robots.txt and knows what can be wrong with it, so ask it rather
        // than keeping a second copy of that knowledge here. Guarded because a project
        // can be on a leap that predates the command.
        if ($this->getApplication()?->has('leap:robots')) {
            $checks[] = [
                'robots.txt',
                $this->callSilently('leap:robots', ['--check' => true]) === self::SUCCESS,
                'php artisan leap:robots says what is wrong with it',
            ];
        }

        if ($missing = $this->missingGitignoreRules()) {
            $checks[] = ['.gitignore', false, 'add '.implode(' and ', $missing).' — compiled on request, not source'];
        } else {
            $checks[] = ['.gitignore', true, ''];
        }

        if (file_exists($config = base_path('config/leap.php'))) {
            $checks[] = [
                'tinymce content_css',
                ! str_contains((string) file_get_contents($config), "// 'content_css' => '/css/tinymce.css',"),
                'uncomment leap.tinymce.options.content_css — rich text in the admin does not match the site',
            ];

            // The value the site runs with, not the text in the file: a config published
            // before Leap had images has no section to read, and was given a tick for it
            // while every image went out at full size.
            $checks[] = [
                'leap.images',
                (bool) config('leap.images.enabled'),
                "php artisan leap:template turns it on, or add 'images' => ['enabled' => true] to config/leap.php. Until then every image the template renders is served at full size",
            ];
        }

        if ($this->imageresizeInstalled()) {
            $checks[] = [
                'nickdekruijk/imageresize',
                false,
                'composer remove nickdekruijk/imageresize, once the views use <x-leap::responsive-image>: it answers image URLs alongside leap.images',
            ];
        }

        if (file_exists($seeder = base_path('database/seeders/DatabaseSeeder.php'))) {
            $contents = (string) file_get_contents($seeder);

            if (file_exists(base_path('database/seeders/PageSeeder.php'))) {
                $checks[] = ['PageSeeder registered', str_contains($contents, 'PageSeeder'), 'php artisan db:seed skips the sample pages'];
            }

            $checks[] = [
                'model events during seeding',
                ! str_contains($contents, 'WithoutModelEvents'),
                'remove the trait — leap generates slugs on a model event, so seeded items get none',
            ];
        }

        if (file_exists($user = base_path('app/Models/User.php'))) {
            $contents = (string) file_get_contents($user);
            $patched = $this->patchedUserModel($contents);

            $checks[] = [
                'Leap traits on User',
                $patched === $contents,
                $patched === null
                    ? 'app/Models/User.php is not a shape this can read — add the traits by hand'
                    : 'php artisan leap:template adds them — /admin has no roles and no passkey login without them',
            ];
        }

        if (file_exists($provider = base_path('app/Providers/AppServiceProvider.php'))) {
            $contents = (string) file_get_contents($provider);
            $visited = str_contains($contents, 'filesystems.disks.public.url');

            // The config is asked last: once the line is in, it has already changed the answer.
            if ($visited || $this->publicDiskFollowsAppUrl()) {
                $checks[] = [
                    'files follow the visited address',
                    $visited,
                    'php artisan leap:template adds '.self::VISITED_ADDRESS.' to AppServiceProvider, or an svg is missing on any address other than APP_URL',
                ];
            }

            $secured = str_contains($contents, 'withSecuredEncoding');
            $checks[] = [
                'Markdown mail escaping',
                $secured,
                'php artisan leap:template adds Markdown::withSecuredEncoding() to AppServiceProvider, or a name typed into a form can become a link in a mail',
            ];

            if ($secured) {
                $checks[] = [
                    'Laravel '.self::SECURED_MARKDOWN_SINCE.' or later for that escaping',
                    self::securedMarkdownWorksOn($this->laravel->version()),
                    'composer update laravel/framework: on '.$this->laravel->version().' the escaping can be bypassed, and does nothing once views are cached',
                ];
            }
        }

        if ($missing = $this->missingFrontendPackages()) {
            $checks[] = ['frontend packages', false, 'composer require '.implode(' ', $missing)];
        } else {
            $checks[] = ['frontend packages', true, ''];
        }

        foreach ($this->localesMissingFrameworkTranslations() as $code) {
            $checks[] = ["Laravel's own strings in {$code}", false, 'php artisan lang:add '.$code.' — validation errors and password mails stay English'];
        }

        $checks[] = ['Larastan', is_dir(base_path('vendor/larastan/larastan')), 'composer require --dev larastan/larastan'];

        if (file_exists(base_path('composer.json'))) {
            $checks[] = [
                'composer types:check',
                $this->composerScript('types:check') !== null,
                'php artisan leap:template adds it, or add "types:check": "'.self::TYPES_CHECK.'" to the scripts in composer.json',
            ];
        }

        foreach ($this->modelsWithoutContentContract() as $class) {
            $checks[] = [
                $class.' implements Content',
                false,
                'add `implements Content` (App\Contracts\Content), or static analysis does not know what the page engine reads from it',
            ];
        }

        $this->newLine();
        $this->line('<fg=yellow>install:</>');

        $failed = 0;
        foreach ($checks as [$label, $ok, $fix]) {
            if ($ok) {
                $this->line('  <fg=green>✓</> <fg=gray>'.$label.'</>');

                continue;
            }

            $failed++;
            $this->line('  <fg=red>✗ '.$label.'</> — '.$fix);
        }

        return $failed;
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        // Report differences without touching anything
        if ($this->option('diff')) {
            return $this->showDiff();
        }

        // --fresh is a complete, unattended install: skip the production guard too.
        if ($this->option('fresh')) {
            $this->input->setOption('force', true);
        }

        // Don't run in production
        if (! $this->confirmToProceed()) {
            return 1;
        }

        // Publish the config (the content registry lives in config/leap.php)
        if (! file_exists('config/leap.php') && $this->auto(
            'Publish leap config file?',
            true,
            'config/leap.php: locales, the content-type registry and the admin settings. The template edits it.',
        )) {
            $this->call('vendor:publish', ['--provider' => 'NickDeKruijk\Leap\ServiceProvider', '--tag' => 'config']);
        }

        // The site itself. These are one decision because they are one thing: the
        // controller routes what the model holds, the model needs its table, the module
        // is built from the concern, and the layout renders <livewire:search /> whether
        // or not the component is there. Any one of them missing is a broken install
        // rather than a smaller one. HeadServiceProvider belongs to the same group: the
        // layout renders nothing but `@head` between <head> and </head>, so without it
        // every page ships without a title.
        $this->copyGroup(
            'the page tree',
            'Routing, the Page model and its table, the /admin editor, the live search and the document head. They only work together.',
            [
                'app/Http/Controllers/PageController.php' => 'PageController',
                'app/Contracts/Content.php' => 'Content contract',
                'app/Models/Page.php' => 'Page model',
                'database/migrations/2025_01_03_094203_create_pages_table.php' => 'pages table migration',
                'app/Leap/Page.php' => 'Page model Leap module',
                'app/Leap/Concerns/ContentSections.php' => 'ContentSections concern',
                'app/Livewire/Search.php' => 'Search Livewire component',
                'app/Support/SiteSearch.php' => 'SiteSearch, what a search term finds',
                'app/Providers/HeadServiceProvider.php' => 'HeadServiceProvider',
            ],
        );

        $this->registerHeadServiceProvider();

        // An svg comes from the address the site is visited at, not from APP_URL
        $this->serveFilesFromVisitedAddress();

        // Form input in Markdown mail stays text, not links
        $this->secureMarkdownMail();

        // The rest is genuinely optional: the site stands without it.
        $this->copyOrReplace('database/seeders/PageSeeder.php', 'PageSeeder', 'Sample content: a home page and a few children, in every locale. Delete once the site has its own.');

        // TinyMCE editor content styles, so rich-text matches the frontend in the editor
        $this->copyOrReplace('public/css/tinymce.css', 'TinyMCE editor stylesheet', 'Makes rich text in the admin look like the frontend, so editors see what they get.');
        $this->enableTinymceContentCss();

        // Uploaded media lives on the public disk and is served from /storage
        $this->linkStorage();

        // The template's images are all <x-leap::responsive-image>, which needs the
        // feature the component belongs to switched on.
        $this->enableImages();

        // Generated assets are not source. After the step above, because that is what
        // decides where the resized copies land.
        $this->ignoreCompiledAssets();

        // Starter feature tests for the copied template code, run under the host's suite.
        // One decision: they all cover the page tree that was just installed, and picking
        // three of five is not a choice anyone means to make.
        $this->copyGroup(
            'the starter tests',
            'Cover the code just copied — routing, slugs, locales, search, the breadcrumb and the SEO tags. They run in your own suite.',
            [
                'tests/Concerns/ReadsTheSiteLanguage.php' => 'Site language helper',
                'tests/Concerns/ResolvesContentPaths.php' => 'Content path helper',
                'tests/Feature/BreadcrumbTest.php' => 'Breadcrumb test',
                'tests/Feature/PageRoutingTest.php' => 'PageRouting test',
                'tests/Feature/SectionAttributeTest.php' => 'Section attribute test',
                'tests/Feature/HasSlugTest.php' => 'HasSlug test',
                'tests/Feature/ItemsSectionTest.php' => 'Items section test',
                'tests/Feature/MultilingualTest.php' => 'Multilingual test',
                'tests/Feature/PreviewTest.php' => 'Preview test',
                'tests/Feature/SearchTest.php' => 'Search test',
                'tests/Feature/SearchPageTest.php' => 'Search results page test',
                'tests/Feature/SeoTest.php' => 'SEO test',
                'tests/Feature/SectionRenderTest.php' => 'Section render test',
            ],
        );

        // The sitemap first: routes match in the order they are registered, and the
        // catch-all below takes everything left.
        $sitemap = "Route::get('sitemap.xml', [PageController::class, 'sitemap'])->name('sitemap');\n";
        if (! $this->routeExists("PageController::class, 'sitemap'") && $this->auto(
            'Add sitemap.xml route?',
            true,
            'Publishes /sitemap.xml, built from the pages and content types. For search engines.',
        )) {
            $this->importPageController();
            $this->updateFile(base_path('routes/web.php'), fn (string $file): string => $file.$sitemap);
        }

        // Laravel's welcome page out and the catch-all in, as one decision.
        $this->serveFromThePageTree();

        // Ask to delete default js/app.js, app/bootstrap.js and css/app.css
        $this->deleteFile('resources/js/app.js');
        $this->deleteFile('resources/js/bootstrap.js');
        $this->deleteFile('resources/css/app.css');
        // Leap serves /robots.txt from a route, because the Sitemap line in it has to be
        // an absolute URL and that address is different per environment. Laravel's
        // skeleton file would win over that route without saying so: the web server
        // answers a file that exists without asking PHP.
        $this->deleteFile(
            'public/robots.txt',
            'Leap serves /robots.txt itself, with the sitemap in it. This file would win over that route without saying so: the web server answers it without asking PHP.',
        );
        // Laravel's stock ExampleTest asserts GET / returns 200 for the static welcome
        // page; the homepage is now DB-driven (PageController), so it would fail. The
        // template's PageRoutingTest covers routing properly instead.
        $this->deleteFile('tests/Feature/ExampleTest.php');

        // Ask to copy scss files, views and javascript
        $this->copyDir('resources/css', 'SCSS files');
        $this->copyDir('resources/views', 'template views');
        $this->copyDir('resources/js', 'JavaScript files');

        // The tag filter, then the content types that carry it (both before migrate/seed,
        // so their migrations run). Tags stand on their own, so they are asked for even
        // when there is no content type yet.
        $tags = $this->installTagFilter();
        $this->generateContentTypes($tags);

        // Register the PageSeeder so `php artisan db:seed` seeds sample pages
        $this->registerPageSeeder();

        // …and let its models fire the events their slugs are generated on
        $this->unmuteModelEvents();

        // Choose languages (must run before seeding — the seeders read leap.locales)
        $this->configureLocales();

        // Add the traits/contract the User model needs for Leap, or say what to add
        $this->patchUserModel();

        // Last question, and the only one that leaves the machine. It cannot go after the
        // migrations, though: nickdekruijk/settings ships one, and a run that migrated
        // before installing it left the settings table missing and the homepage at a 500.
        $this->suggestFrontendPackages();

        // Laravel's own strings in the chosen languages. After the packages above because it
        // is the same kind of step (Packagist, then a subprocess), and after configureLocales()
        // because it only installs the languages that were picked.
        $this->installFrameworkTranslations();

        // Larastan, phpstan.neon and composer types:check. With the other dev dependencies,
        // for the same reason: Packagist, then nothing at runtime.
        $this->installStaticAnalysis();

        // Offer to run migrations and seed the sample pages
        $this->runMigrationsAndSeed();

        // …and to create a user with a role, the last thing standing between a migrated
        // database and an admin panel that opens
        $this->createAdminUser();

        // Closing summary with the remaining manual steps
        $this->printNextSteps();
    }

    /**
     * Register the copied PageSeeder in DatabaseSeeder::run() so `php artisan
     * db:seed` (and `migrate --seed`) seed the sample pages. No-op if the call
     * is already present or DatabaseSeeder can't be located.
     */
    protected function registerPageSeeder(): void
    {
        // Registering a seeder that was never copied is worse than not registering one:
        // DatabaseSeeder would call a class that does not exist, so `php artisan db:seed`
        // fatals — on the whole project, not just the sample pages.
        if (! file_exists(base_path('database/seeders/PageSeeder.php'))) {
            return;
        }

        $path = base_path('database/seeders/DatabaseSeeder.php');
        if (! file_exists($path)) {
            return;
        }

        $contents = file_get_contents($path);
        if (str_contains($contents, 'PageSeeder')) {
            return;
        }

        // Insert the call as the first statement inside run() { ... }
        $patched = preg_replace(
            '/(function run\(\)(?:\s*:\s*void)?\s*\{)/',
            "$1\n        \$this->call(\\Database\\Seeders\\PageSeeder::class);",
            $contents,
            1
        );

        if ($patched && $patched !== $contents && $this->auto(
            'Register PageSeeder in DatabaseSeeder?',
            true,
            'So php artisan db:seed creates the sample pages too.',
        )) {
            file_put_contents($path, $patched);
            $this->info('Registered PageSeeder in DatabaseSeeder');
        }
    }

    /**
     * Register the copied HeadServiceProvider in bootstrap/providers.php. Without it the
     * provider is never booted, `@head` resolves to nothing, and every page ships with no
     * title, no description and no Open Graph at all.
     *
     * No-op when the provider was not copied, when the file is missing (a pre-Laravel-11
     * layout keeps its providers in config/app.php), or when it is already listed.
     */
    protected function registerHeadServiceProvider(): void
    {
        if (! file_exists(base_path('app/Providers/HeadServiceProvider.php'))) {
            return;
        }

        $path = base_path('bootstrap/providers.php');
        if (! file_exists($path)) {
            $this->warn('bootstrap/providers.php not found — register App\Providers\HeadServiceProvider yourself, or the site renders no <head>.');

            return;
        }

        $contents = file_get_contents($path);
        if (str_contains($contents, 'HeadServiceProvider')) {
            return;
        }

        // Appended to the returned array, before its closing bracket. Anchored on the
        // last "];" in the file so a provider list spanning several lines is matched
        // whatever is in it.
        $patched = preg_replace(
            '/\n(\s*)\];(\s*)$/',
            "\n$1    App\\Providers\\HeadServiceProvider::class,\n$1];$2",
            $contents,
            1
        );

        if ($patched && $patched !== $contents && $this->auto(
            'Register HeadServiceProvider in bootstrap/providers.php?',
            true,
            'Without it every page renders an empty <head> — no title, no description, no Open Graph.',
        )) {
            file_put_contents($path, $patched);
            $this->info('Registered HeadServiceProvider in bootstrap/providers.php');
        }
    }

    /**
     * The first Laravel release in which Markdown::withSecuredEncoding() does what it says.
     * Before it the switch could be bypassed with a backslash, did nothing once the views
     * were cached (GHSA-5xc4-gpwg-p8wq) and let quotes break out of an attribute such as a
     * button URL (GHSA-58jq-583v-r2jw).
     */
    public const SECURED_MARKDOWN_SINCE = '13.44.1';

    /**
     * Whether Markdown::withSecuredEncoding() is sound on this Laravel version.
     */
    public static function securedMarkdownWorksOn(string $version): bool
    {
        return version_compare($version, self::SECURED_MARKDOWN_SINCE, '>=');
    }

    /**
     * Turn on Markdown::withSecuredEncoding() in AppServiceProvider::boot().
     *
     * A Markdown mail writes {{ $name }} into Markdown, and Blade escapes HTML, not
     * Markdown. A name like "[Win](https://...)" typed into a public form therefore
     * becomes a real link, in a mail that often goes to whatever address the visitor
     * filled in, with the site as the sender. The switch escapes Markdown as well.
     *
     * No-op when the provider is missing or already has the call. A provider without a
     * boot() it can find is left alone, with a line on what to add.
     */
    protected function secureMarkdownMail(): void
    {
        $path = base_path('app/Providers/AppServiceProvider.php');
        if (! file_exists($path)) {
            return;
        }

        $contents = (string) file_get_contents($path);
        if (str_contains($contents, 'withSecuredEncoding')) {
            return;
        }

        $patched = $this->patchedAppServiceProvider($contents);
        if ($patched === null) {
            $this->warn('app/Providers/AppServiceProvider.php has no boot() this can read: add Illuminate\Mail\Markdown::withSecuredEncoding() to it yourself, or a name typed into a form can become a link in a mail.');

            return;
        }

        if (! $this->auto(
            'Escape form input in Markdown mail?',
            true,
            'Markdown::withSecuredEncoding() in AppServiceProvider: without it a name typed into a form can become a link in a mail sent as this site.',
        )) {
            return;
        }

        if ($this->updateFile($path, fn (): string => $patched)) {
            $this->info('Turned on Markdown::withSecuredEncoding() in AppServiceProvider');
        }

        if (! self::securedMarkdownWorksOn($this->laravel->version())) {
            $this->warn('Laravel '.$this->laravel->version().' does not escape Markdown mail reliably yet: composer update laravel/framework to '.self::SECURED_MARKDOWN_SINCE.' or later.');
        }
    }

    /**
     * AppServiceProvider with the switch as the first statement of boot(), replacing the
     * `//` placeholder of a fresh app, and the import added. Null when boot() is not found.
     */
    protected function patchedAppServiceProvider(string $contents): ?string
    {
        // Another class already answers to Markdown here: call the mail one by its full name.
        $imported = preg_match('/^use\s+Illuminate\\\\Mail\\\\Markdown;/m', $contents) === 1;
        $clash = ! $imported && preg_match('/^use\s+[^;]*\\\\Markdown;/m', $contents) === 1;
        $class = $clash ? '\Illuminate\Mail\Markdown' : 'Markdown';

        $call = "\n        // Escape Markdown in what {{ }} writes into a Markdown mail, so a name typed into a"
            ."\n        // form cannot become a link in a mail sent as this site."
            ."\n        {$class}::withSecuredEncoding();";

        $patched = $this->firstInBoot($contents, $call);

        if ($patched === null || $imported || $clash) {
            return $patched;
        }

        // In alphabetical order among the imports, the way Pint would put it.
        $import = 'use Illuminate\Mail\Markdown;';
        preg_match_all('/^use\s+[^;(]+;$/m', $patched, $uses, PREG_OFFSET_CAPTURE);
        foreach ($uses[0] as [$line, $offset]) {
            if (strcmp($line, $import) > 0) {
                return substr_replace($patched, $import."\n", $offset, 0);
            }
        }

        if ($last = end($uses[0])) {
            $offset = $last[1] + strlen($last[0]);

            return substr_replace($patched, "\n".$import, $offset, 0);
        }

        return preg_replace('/^(namespace\s+[^;]+;)$/m', "$1\n\n".$import, $patched, 1);
    }

    /**
     * $code at the start of boot(), replacing the `//` placeholder of a fresh
     * app. Null when boot() is not found.
     */
    protected function firstInBoot(string $contents, string $code): ?string
    {
        if (! preg_match(
            '/public\s+function\s+boot\(\)(?:\s*:\s*void)?\s*\{(\s*\/\/[ \t]*(?=\n\s*\}))?/',
            $contents,
            $match,
            PREG_OFFSET_CAPTURE,
        )) {
            return null;
        }

        $end = $match[0][1] + strlen($match[0][0]);
        $rest = substr($contents, $end);
        $before = substr($contents, 0, $end - strlen($match[1][0] ?? ''));

        // An empty line before whatever boot() already did
        return $before.$code.(preg_match('/^\s*\}/', $rest) ? '' : "\n").$rest;
    }

    /**
     * The line that makes the public disk follow the request.
     */
    private const VISITED_ADDRESS = "config(['filesystems.disks.public.url' => url('storage')]);";

    /**
     * Whether the public disk is still addressed through APP_URL, the way Laravel ships it.
     * A bucket, a CDN or a relative address was chosen on purpose and is left alone.
     */
    protected function publicDiskFollowsAppUrl(): bool
    {
        return config('filesystems.disks.public.driver') === 'local'
            && config('filesystems.disks.public.url') === rtrim((string) config('app.url'), '/').'/storage';
    }

    /**
     * Let the public disk follow the address the site is visited at, in
     * AppServiceProvider::boot().
     *
     * A file leap does not resize, such as an svg, is served by the address of its disk,
     * and Laravel builds that from APP_URL. A new site is usually looked at on a test
     * address while APP_URL already names the domain it will launch on, which still leads
     * to the old site: every svg is a 404 there, and nothing shows it locally. Outside a
     * request url() answers with APP_URL, so a queued mail or a command sees no change.
     *
     * No-op when the provider is missing, already sets the address, or the disk is not the
     * one Laravel ships. A provider without a boot() it can find is left alone, with a line
     * on what to add.
     */
    protected function serveFilesFromVisitedAddress(): void
    {
        $path = base_path('app/Providers/AppServiceProvider.php');
        if (! file_exists($path)) {
            return;
        }

        $contents = (string) file_get_contents($path);
        if (str_contains($contents, 'filesystems.disks.public.url') || ! $this->publicDiskFollowsAppUrl()) {
            return;
        }

        $patched = $this->patchedForVisitedAddress($contents);
        if ($patched === null) {
            $this->warn('app/Providers/AppServiceProvider.php has no boot() this can read: add '.self::VISITED_ADDRESS.' to it yourself, or an svg is missing on any address other than APP_URL.');

            return;
        }

        if (! $this->auto(
            'Serve files from the address the site is visited at?',
            true,
            'One line in AppServiceProvider: without it an svg comes from APP_URL, and is missing on a test address while that domain still leads to the old site.',
        )) {
            return;
        }

        if ($this->updateFile($path, fn (): string => $patched)) {
            $this->info('Files on the public disk follow the address the site is visited at');
        }
    }

    /**
     * AppServiceProvider with that line in boot(). Null when boot() is not found.
     */
    protected function patchedForVisitedAddress(string $contents): ?string
    {
        return $this->firstInBoot($contents, "\n        // Files that are not resized, such as an svg, come from the address the site is"
            ."\n        // visited at. APP_URL may still lead to another server, as it does before a launch."
            ."\n        ".self::VISITED_ADDRESS);
    }

    /**
     * Drop WithoutModelEvents from DatabaseSeeder, which a fresh Laravel app ships with
     * enabled.
     *
     * A leap model generates its slug on the saving event (HasSlug), so muting events
     * for the seed run leaves every seeded item with a null slug: its detail page is
     * unreachable, its links render as "/news/", and it silently drops out of the
     * sitemap. The pages escape it — PageSeeder writes their slugs literally — so the
     * damage is limited to content items, which is exactly what makes it hard to spot.
     *
     * Muting cannot be undone from a nested seeder either: Model::withoutEvents() unsets
     * the dispatcher outright, so PageSeeder cannot restore it for its own run. The
     * trait has to go.
     */
    protected function unmuteModelEvents(): void
    {
        $path = base_path('database/seeders/DatabaseSeeder.php');
        if (! file_exists($path)) {
            return;
        }

        $contents = file_get_contents($path);
        if (! str_contains($contents, 'WithoutModelEvents')) {
            return;
        }

        $patched = preg_replace(
            [
                '/^use Illuminate\\\\Database\\\\Console\\\\Seeds\\\\WithoutModelEvents;\r?\n/m',
                '/^[ \t]*use WithoutModelEvents;\r?\n(\r?\n)?/m',
            ],
            '',
            $contents,
        );

        if ($patched && $patched !== $contents && $this->auto(
            'Remove WithoutModelEvents from DatabaseSeeder?',
            true,
            'Leap generates slugs on a model event; muting them seeds items without one.',
        )) {
            file_put_contents($path, $patched);
            $this->info('Removed WithoutModelEvents from DatabaseSeeder');
        }
    }

    /**
     * Point leap.tinymce.options.content_css at the copied /css/tinymce.css so the
     * rich-text editor loads the frontend button/prose styles. No-op when the leap
     * config isn't published, or the key is already customised.
     */
    protected function enableTinymceContentCss(): void
    {
        $config = base_path('config/leap.php');
        if (! file_exists($config)) {
            return;
        }

        $contents = file_get_contents($config);
        $commented = "// 'content_css' => '/css/tinymce.css',";
        if (str_contains($contents, $commented)) {
            $contents = str_replace($commented, "'content_css' => '/css/tinymce.css',", $contents);
            file_put_contents($config, $contents);
            $this->info('Enabled leap.tinymce.content_css → /css/tinymce.css');
        }
    }

    /**
     * Switch leap.images on.
     *
     * Every image the template renders goes through <x-leap::responsive-image>, and
     * with the feature off that component emits a plain <img> of the original — a
     * page of 8 megapixel photographs at full size. It ships off because a site
     * still running nickdekruijk/imageresize would otherwise have two packages
     * answering overlapping routes; a fresh install has no such thing.
     *
     * Only the master switch: the widths the template asks for are the shipped
     * defaults. No-op when the leap config isn't published, or when it has already
     * been answered either way.
     *
     * A config published before Leap had images has no section to flip. It gets a
     * small one with only the switch, since Leap merges its own config into the
     * published one key by key and fills in the rest.
     */
    protected function enableImages(): void
    {
        $config = base_path('config/leap.php');

        if (! file_exists($config)) {
            return;
        }

        if ($this->imageresizeInstalled()) {
            $this->warn('nickdekruijk/imageresize is still installed and answers image URLs alongside leap.images. Remove it once the views use <x-leap::responsive-image>.');
        }

        if (! array_key_exists('images', (array) include $config)) {
            $this->addImagesSection($config);

            return;
        }

        $at = $this->imagesDisabledAt();

        if ($at === null) {
            return;
        }

        $contents = (string) file_get_contents($config);
        file_put_contents($config, substr_replace($contents, "'enabled' => true,", $at, strlen(self::IMAGES_OFF)));

        $this->info('Enabled leap.images — resized copies are served from /'.trim((string) config('leap.images.route', 'img'), '/'));
    }

    private const IMAGES_OFF = "'enabled' => false,";

    /**
     * Where leap.images turns itself off in the config on disk, or null when it does
     * not — no config published, already on, or a file this cannot read with any
     * confidence.
     *
     * Read from the file rather than from config(): this runs in the same process that
     * published it, which loaded its configuration before that file existed. And
     * bounded to what follows the section header, so a false somewhere else in a
     * 700-line config is never mistaken for this one.
     */
    protected function imagesDisabledAt(): ?int
    {
        $config = base_path('config/leap.php');

        if (! file_exists($config)) {
            return null;
        }

        $contents = (string) file_get_contents($config);
        $section = strpos($contents, "'images' => [");

        if ($section === false) {
            return null;
        }

        $at = strpos($contents, self::IMAGES_OFF, $section);

        return $at !== false && $at - $section < 600 ? $at : null;
    }

    private const IMAGES_SECTION = <<<'PHP'

            /*
            |--------------------------------------------------------------------------
            | images
            |--------------------------------------------------------------------------
            |
            | Added by leap:template. Only the master switch: route, disk and widths
            | come from Leap's own config, which Leap merges into this one key by key.
            | Without it <x-leap::responsive-image> serves every image at full size.
            |
            */
            'images' => [
                'enabled' => true,
            ],

        PHP;

    /**
     * Add an images section that turns the feature on, as the last key of the config.
     */
    protected function addImagesSection(string $config): void
    {
        $contents = (string) file_get_contents($config);

        if (! preg_match('/\n\];\s*\z/', $contents, $match, PREG_OFFSET_CAPTURE)) {
            $this->warn("config/leap.php does not end the way it was published, so leap.images was not turned on. Add 'images' => ['enabled' => true] to it by hand.");

            return;
        }

        $written = $this->updateFile($config, function (string $contents) use ($match): string {
            $head = rtrim(substr($contents, 0, $match[0][1]));

            // The key before it may be written without a trailing comma.
            if (! str_ends_with($head, ',') && ! str_ends_with($head, '[')) {
                $head .= ',';
            }

            return $head."\n".self::IMAGES_SECTION."\n];\n";
        });

        if ($written) {
            $this->info('Enabled leap.images in a new section of config/leap.php');
        }
    }

    /**
     * Is the package leap.images replaces still part of the project? Asked of
     * composer.json as well as vendor/, so a require that was never installed counts,
     * and so does an install that composer.json no longer mentions.
     */
    protected function imageresizeInstalled(): bool
    {
        $package = 'nickdekruijk/imageresize';

        if (is_dir(base_path('vendor/'.$package))) {
            return true;
        }

        if (! file_exists($composer = base_path('composer.json'))) {
            return false;
        }

        $json = json_decode((string) file_get_contents($composer), true);

        return isset($json['require'][$package]) || isset($json['require-dev'][$package]);
    }

    /**
     * Ask for the shared tag filter and copy what it is made of. Returns the answer, so
     * the content types generated below know whether to carry the relation.
     *
     * Its own step rather than part of generateContentTypes(), because none of these six
     * files needs a content type to exist: the tags live in their own two tables and reach
     * a model through a polymorphic relation. Asking inside the content-type step meant a
     * project that did not know its content types yet — the common case on a fresh site —
     * was never asked, and silently got no tags. leap:content picks up an existing
     * App\Models\Tag on its own, so tags first and content types later is a valid order.
     */
    protected function installTagFilter(): bool
    {
        $files = [
            'app/Traits/HasTags.php' => 'HasTags trait',
            'app/Models/Tag.php' => 'Tag model',
            'app/Leap/Tag.php' => 'Tag Leap module',
            'database/factories/TagFactory.php' => 'Tag factory',
            'database/migrations/2025_01_03_094210_create_tags_table.php' => 'tags table migration',
            'database/migrations/2025_01_03_094211_create_taggables_table.php' => 'taggables table migration',
        ];

        // A project that already has the whole filter has answered this: no removes nothing
        // and yes copies what is already there, so a re-run asking again is a question with
        // one meaningful answer. An explicit --tags/--no-tags still decides, because that is
        // someone saying it on purpose. copyGroup runs either way, so a stub a later release
        // changed is still offered per file, the way every other copy is.
        $installed = collect($files)->keys()->every(fn (string $file): bool => file_exists(base_path($file)));

        $tags = $installed && $this->option('tags') === null
            ? true
            : $this->confirmStep(
                'tags',
                'Add the shared tag filter?',
                true,
                'One tag vocabulary across every content type, with filter chips above each overview. Applies to the types generated below and to any added later.',
            );

        if ($tags) {
            // The question above was the decision. The trait, the model, its admin module,
            // the factory and the two migrations are what a tag filter is made of, not five
            // more things to weigh — and HasTags used to be asked before the question that
            // decides whether App\Models\Tag, the class it points at, exists at all.
            $this->copyGroup(
                'the tag filter',
                'One tag vocabulary across all content types, with filter chips above each overview.',
                $files,
                ask: false,
            );
        }

        return $tags;
    }

    /**
     * Generate the chosen content types (--models, or the News,Event default), each via
     * `leap:content`. Runs before migrate/seed so the new migrations run.
     *
     * @param  bool  $tags  The answer installTagFilter() already took
     */
    protected function generateContentTypes(bool $tags): void
    {
        $models = $this->resolveModels();
        if (empty($models)) {
            return;
        }

        // The registry lives in config/leap.php — leap:content appends to it.
        if (! file_exists(base_path('config/leap.php'))) {
            $this->call('vendor:publish', ['--provider' => 'NickDeKruijk\Leap\ServiceProvider', '--tag' => 'config']);
        }

        foreach ($models as [$name, $archetype, $plural]) {
            $args = ['name' => $name];
            if ($archetype) {
                $args['--archetype'] = $archetype;
            }
            if ($plural) {
                $args['--plural'] = $plural;
            }
            if (! $tags) {
                $args['--no-tags'] = true;
            }
            // Propagate --force only when the installer itself is forced (--fresh/--force):
            // it bypasses leap:content's production guard and lets it overwrite. A plain
            // interactive install leaves it off, so existing generated models are kept.
            if ($this->option('force')) {
                $args['--force'] = true;
            }
            $this->call('leap:content', $args);
        }

        // leap:content leaves an already-registered type where it is, so on a re-run the
        // registry can keep a stale order. Reorder it to the requested --models order
        // (generated types first, in order; any other existing types kept after), so the
        // menu, sections and teasers follow the command.
        $this->reorderContentRegistry(array_map(
            fn (array $model): string => Str::kebab($model[2] ?: Str::plural($model[0])),
            $models
        ));
    }

    /**
     * Rewrite config('leap.content') so the given keys lead, in the given order, followed
     * by any other registered types in their current order. No-op when already ordered so
     * or when the config or its array can't be located.
     *
     * @param  array<int, string>  $keys
     */
    protected function reorderContentRegistry(array $keys): void
    {
        $path = base_path('config/leap.php');
        if (! file_exists($path)) {
            return;
        }

        $contents = file_get_contents($path);

        // The real array only — anchored so the doc-comment example ("| 'content' => [")
        // is never matched. Entries carry no brackets, so the first ] closes the array.
        // Reuse ContentCommand's canonical expression so the two never drift.
        if (! preg_match(ContentCommand::CONTENT_ARRAY, $contents, $m)) {
            return;
        }

        preg_match_all("/^[ \t]*'([^']+)'\s*=>.*$/m", $m[2], $entries, PREG_SET_ORDER);
        if (empty($entries)) {
            return;
        }

        $byKey = [];
        foreach ($entries as $entry) {
            $byKey[$entry[1]] = trim($entry[0]);
        }

        $ordered = [];
        foreach ($keys as $key) {
            if (isset($byKey[$key])) {
                $ordered[$key] = $byKey[$key];
            }
        }
        foreach ($byKey as $key => $line) {
            $ordered[$key] ??= $line;
        }

        if (array_keys($ordered) === array_keys($byKey)) {
            return;
        }

        $indent = $m[1];
        $body = implode("\n", array_map(fn (string $line): string => $indent.'    '.$line, $ordered));
        $patched = preg_replace(
            ContentCommand::CONTENT_ARRAY,
            $indent."'content' => [\n".$body."\n".$indent.']',
            $contents,
            1
        );

        if ($patched !== null && $patched !== $contents) {
            file_put_contents($path, $patched);
            $this->info('Reordered leap.content to match --models: '.implode(', ', array_keys($ordered)));
        }
    }

    /**
     * The content types to generate: from --models, or the interactive prompt, or the
     * News,Event default under --fresh. Each entry is [Name, archetype|null, plural|null].
     *
     * @return array<int, array{0: string, 1: ?string, 2: ?string}>
     */
    protected function resolveModels(): array
    {
        $raw = $this->option('models');
        if ($raw === null) {
            $raw = $this->option('fresh')
                ? 'News,Event'
                : text(
                    label: 'Which content types?',
                    default: 'News,Event',
                    hint: 'Comma list, named in English whatever the site speaks — they become classes and tables, never URLs. The archetype is guessed from the name: news is dated, event has start/end times, anything else is hand-ordered. Override with Name:archetype. Empty for none.',
                );
        }

        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        return collect(explode(',', $raw))
            ->map(fn (string $item): string => trim($item))
            ->filter()
            ->map(fn (string $item): array => array_pad(array_map('trim', explode(':', $item)), 3, null))
            ->values()
            ->all();
    }

    /**
     * Copy a lang/<code>.json for each chosen language.
     *
     * The views are written in English, so English needs no file — Laravel falls back to
     * the key. Every other language is a normal translation of those keys, and only the
     * ones actually chosen are worth copying, which is why this runs after the language
     * picker rather than asking about a fixed language before it.
     *
     * @param  array<int, string>  $chosen  Locale codes, in the order they were picked
     */
    protected function installTranslations(array $chosen): void
    {
        foreach ($chosen as $code) {
            if ($code === 'en') {
                continue;
            }

            if (! file_exists(__DIR__.'/../../stubs/template/lang/'.$code.'.json')) {
                $this->warn("No translations shipped for '{$code}' — the frontend strings stay English until you add lang/{$code}.json.");

                continue;
            }

            $this->copyOrReplace(
                'lang/'.$code.'.json',
                ($this->localeNames[$code] ?? $code).' translations',
                'The frontend strings (search, read more, …). Without it they stay English on the '.($this->localeNames[$code] ?? $code).' site.',
            );
        }
    }

    /**
     * Choose languages and write leap.locales + the app locale. One locale →
     * monolingual (leap.locales = null); several → an associative array.
     */
    protected function configureLocales(): void
    {
        $chosen = $this->locales = $this->resolveLocales();

        $this->installTranslations($chosen);

        $config = base_path('config/leap.php');
        if (! file_exists($config)) {
            $this->warn('config/leap.php not found — set leap.locales by hand.');

            return;
        }

        $contents = file_get_contents($config);
        $default = $chosen[0] ?? 'nl';

        if (count($chosen) <= 1) {
            $localesPhp = 'null';
        } else {
            $pairs = collect($chosen)
                ->map(fn (string $code): string => "'{$code}' => '".addslashes($this->localeNames[$code] ?? $code)."'")
                ->implode(', ');
            $localesPhp = "[{$pairs}]";
        }

        if (! preg_match("/'locales'\s*=>\s*null/", $contents)) {
            // Someone configured the languages by hand. Leave .env alone too: APP_LOCALE
            // may well disagree with the first locale on purpose — it steers the admin,
            // the console, queues and mail, not the site's URLs — and resetting it here
            // would quietly undo that on every re-run.
            $this->warn('leap.locales is already customised — left untouched, and so is APP_LOCALE.');

            return;
        }

        $contents = preg_replace("/'locales'\s*=>\s*null/", "'locales' => {$localesPhp}", $contents, 1);
        file_put_contents($config, $contents);
        $this->info('Set leap.locales'.($localesPhp === 'null' ? ' (monolingual, '.$default.')' : ': '.implode(', ', $chosen)));

        $env = base_path('.env');
        if (file_exists($env)) {
            $envContents = file_get_contents($env);
            $envContents = $this->setEnvValue($envContents, 'APP_LOCALE', $default);
            $envContents = $this->setEnvValue($envContents, 'APP_FALLBACK_LOCALE', $default);
            file_put_contents($env, $envContents);
            $this->info('Set APP_LOCALE / APP_FALLBACK_LOCALE to '.$default);
        }
    }

    /**
     * Set (or append) a KEY=value line in .env contents. A preg_replace alone only
     * updates a key that is already there; a project whose .env omits APP_LOCALE
     * would otherwise get leap.locales set while APP_LOCALE stayed at its default —
     * the exact mismatch Leap::detectLocale is built to avoid.
     */
    protected function setEnvValue(string $contents, string $key, string $value): string
    {
        if (preg_match('/^'.preg_quote($key, '/').'=.*/m', $contents)) {
            return preg_replace('/^'.preg_quote($key, '/').'=.*/m', $key.'='.$value, $contents);
        }

        return rtrim($contents, "\n")."\n".$key.'='.$value."\n";
    }

    /**
     * The chosen locale codes (first = default). From --locales, or nl only under
     * --no-multilingual / --fresh, or a multiselect with a free "other…" entry.
     *
     * @return array<int, string>
     */
    protected function resolveLocales(): array
    {
        if ($this->option('locales') !== null) {
            return $this->normaliseLocales(explode(',', $this->option('locales')));
        }
        if ($this->option('multilingual') === false || $this->option('fresh')) {
            return ['nl'];
        }

        // Pre-select the languages the project already has, so the picker agrees with the
        // project you are standing in — leap.locales when it names them, the app locale
        // when the site is monolingual. It used to be seeded from the app locale alone, so
        // a re-run on a multilingual site offered one language and silently dropped the
        // rest from every step that reads this answer, the translations first of all. It
        // seeds the suggestion and nothing more: leap.locales decides which locale is
        // served unprefixed, and this writes APP_LOCALE back to match the choice.
        $current = $this->configuredLocales();

        if ($current === []) {
            $locale = app()->getLocale();
            $current = [array_key_exists($locale, $this->localeNames) ? $locale : 'nl'];
        }

        // A locale the picker does not ship a name for (sv, pt-br, whatever the project
        // chose) has to be listed before it can be pre-selected, or it silently drops off
        // the very list it is already in.
        $options = $this->localeNames;
        foreach ($current as $code) {
            $options[$code] ??= $code;
        }

        $chosen = multiselect(
            label: 'Which languages?',
            options: $options + ['other' => 'Anders…'],
            default: $current,
            hint: 'One of them is served on / and the rest under /xx — which one is the next question. Pick just one for a monolingual site.',
        );

        if (in_array('other', $chosen, true)) {
            $chosen = array_values(array_diff($chosen, ['other']));
            while ($code = text('Extra locale code (e.g. sv), empty to stop', hint: 'A two-letter ISO code. It is added after the languages you picked above.')) {
                $chosen[] = $code;
            }
        }

        return $this->promoteDefaultLocale($this->normaliseLocales($chosen), $current[0] ?? null);
    }

    /**
     * Put the default locale first, asking which it is when there is a choice to make.
     *
     * The order used to be whatever the multiselect returned — the order the boxes were
     * ticked, which is invisible on screen: every selected line looks the same, so the one
     * that happens to be first is not the one you can see. Untick the current default and
     * tick it again and it quietly moves to the back, taking / with it. Which language is
     * served unprefixed, and ends up in APP_LOCALE, is worth its own question.
     *
     * @param  array<int, string>  $codes
     * @param  string|null  $current  The locale the project serves today, if it has one
     * @return array<int, string>
     */
    protected function promoteDefaultLocale(array $codes, ?string $current): array
    {
        if (count($codes) < 2) {
            return $codes;
        }

        $default = in_array($current, $codes, true) ? $current : $codes[0];

        $chosen = select(
            label: 'Which language is the default?',
            options: collect($codes)
                ->mapWithKeys(fn (string $code): array => [
                    $code => ($this->localeNames[$code] ?? $code).($code === $current ? ' (current default)' : ''),
                ])
                ->all(),
            default: $default,
            hint: 'Served on / without a prefix, while the others get /'.implode(', /', array_values(array_diff($codes, [$default]))).'. It becomes APP_LOCALE too.',
        );

        return array_merge([$chosen], array_values(array_diff($codes, [$chosen])));
    }

    /**
     * Clean, de-duplicate and RTL-warn a locale list; empty → nl.
     *
     * @param  array<int, string>  $codes
     * @return array<int, string>
     */
    protected function normaliseLocales(array $codes): array
    {
        $codes = collect($codes)->map(fn (string $c): string => strtolower(trim($c)))->filter()->unique()->values()->all();

        // A locale code becomes a lang/ directory and a URL prefix, so reject free-text
        // typos ("english") before they turn into lang/english/ and /english. ISO 639-1,
        // optionally with a region (e.g. pt-br).
        foreach ($codes as $code) {
            if (! preg_match('/^[a-z]{2}(-[a-z]{2})?$/', $code)) {
                $this->warn("Locale [{$code}] is not a valid ISO code (e.g. nl, en, pt-br) — skipped.");
            }
        }
        $codes = array_values(array_filter($codes, fn (string $c): bool => (bool) preg_match('/^[a-z]{2}(-[a-z]{2})?$/', $c)));

        foreach (array_intersect($codes, ['ar', 'he', 'fa', 'ur']) as $rtl) {
            $this->warn("Locale [{$rtl}] is right-to-left; the template CSS has no RTL support yet.");
        }

        return $codes ?: ['nl'];
    }

    /**
     * Check the User model for the traits and contract Leap needs and print a
     * copy-paste snippet for anything missing. Does not modify the model.
     */
    /**
     * The traits and interface Leap needs on the User model: HasRoles for permissions,
     * TwoFactorAuthenticatable for 2FA, and the passkey pair for passkey login.
     *
     * @var array<string, string> short name => fully qualified
     */
    protected array $userModelTraits = [
        'HasRoles' => 'NickDeKruijk\Leap\Traits\HasRoles',
        'TwoFactorAuthenticatable' => 'Laravel\Fortify\TwoFactorAuthenticatable',
        'PasskeyAuthenticatable' => 'Laravel\Passkeys\PasskeyAuthenticatable',
    ];

    protected string $userModelInterface = 'Laravel\Passkeys\Contracts\PasskeyUser';

    /**
     * Add what Leap needs to the User model, or say what to add when it cannot.
     *
     * The installer already patches routes/web.php, DatabaseSeeder and config/leap.php, so
     * leaving four known lines as homework was inconsistent — and without them /admin has no
     * roles, no 2FA and no passkeys. User.php is the most edited file in an app, though, so
     * this follows registerPageSeeder: build the patch, only ask when it actually applies,
     * and fall back to telling you what to add when the file is not the shape we know.
     *
     * The result has to survive the project's own `pint --test`: the laravel preset sorts
     * both imports (ordered_imports) and trait names (ordered_traits), so everything is
     * inserted in sorted position rather than appended.
     */
    protected function patchUserModel(): void
    {
        $path = base_path('app/Models/User.php');
        if (! file_exists($path)) {
            return;
        }

        $contents = (string) file_get_contents($path);
        $patched = $this->patchedUserModel($contents);

        if ($patched === $contents) {
            return;
        }

        if ($patched !== null && $this->auto(
            'Add the Leap traits to your User model?',
            true,
            'HasRoles, 2FA and passkeys. Without them /admin has no roles and nobody can log in with a passkey.',
        )) {
            file_put_contents($path, $patched);
            $this->info('Patched app/Models/User.php');

            return;
        }

        if ($patched !== null) {
            $this->info('Skipping app/Models/User.php');

            return;
        }

        $this->warnAboutUserModel($contents);
    }

    /**
     * The User model with the traits, imports and interface added, or null when the file is
     * not a shape this can patch safely.
     */
    protected function patchedUserModel(string $contents): ?string
    {
        if (! preg_match('/^(?:final\s+)?class\s+User\b/m', $contents, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $split = $m[0][1];
        $head = substr($contents, 0, $split);
        $tail = substr($contents, $split);

        $missingTraits = array_filter(
            $this->userModelTraits,
            fn (string $short): bool => ! preg_match('/\b'.preg_quote($short, '/').'\b/', $tail),
            ARRAY_FILTER_USE_KEY
        );
        $needsInterface = ! str_contains($contents, 'PasskeyUser');

        if ($missingTraits === [] && ! $needsInterface) {
            return $contents;
        }

        // implements PasskeyUser, on the class line itself
        if ($needsInterface) {
            $tail = preg_replace_callback(
                '/^((?:final\s+)?class\s+User\b[^\{]*?)(\s+implements\s+([^\{]+?))?(\s*\{)/m',
                fn (array $m): string => $m[1].' implements '.trim(($m[3] ?? '') ? trim($m[3]).', PasskeyUser' : 'PasskeyUser').$m[4],
                $tail,
                1
            );
        }

        // the trait use statement inside the class, kept alphabetical for ordered_traits
        $traitNames = array_keys($missingTraits);
        if ($traitNames !== []) {
            if (preg_match('/^(\s+)use\s+([A-Za-z0-9_\\, \n\r]+);/m', $tail, $um)) {
                $existing = array_map('trim', explode(',', $um[2]));
                $names = array_values(array_unique(array_merge($existing, $traitNames)));
                sort($names, SORT_NATURAL | SORT_FLAG_CASE);
                $tail = str_replace($um[0], $um[1].'use '.implode(', ', $names).';', $tail);
            } else {
                $names = $traitNames;
                sort($names, SORT_NATURAL | SORT_FLAG_CASE);
                $tail = preg_replace('/(\{)/', "$1\n    use ".implode(', ', $names).";\n", $tail, 1);
            }
        }

        // the imports, likewise sorted for ordered_imports
        $wanted = array_values($missingTraits);
        if ($needsInterface) {
            $wanted[] = $this->userModelInterface;
        }
        $head = $this->withImports($head, $wanted);

        return $head.$tail;
    }

    /**
     * Add fully qualified imports to a file's import block, in pint's order.
     *
     * @param  array<int, string>  $wanted
     */
    protected function withImports(string $head, array $wanted): string
    {
        if (! preg_match_all('/^use\s+([^;]+);$/m', $head, $m, PREG_OFFSET_CAPTURE)) {
            // No imports yet: put them straight after the namespace.
            $lines = implode("\n", array_map(fn (string $c): string => 'use '.$c.';', $wanted));

            return preg_replace('/^(namespace\s+[^;]+;\n)/m', "$1\n".$lines."\n", $head, 1) ?? $head;
        }

        $statements = array_map(fn (array $c): string => $c[0], $m[1]);
        foreach ($wanted as $class) {
            if (! in_array($class, array_map(fn (string $s): string => trim(explode(' as ', $s)[0]), $statements), true)) {
                $statements[] = $class;
            }
        }

        usort($statements, fn (string $a, string $b): int => strcasecmp(
            trim(explode(' as ', $a)[0]),
            trim(explode(' as ', $b)[0]),
        ));

        $first = $m[0][0][1];
        $last = $m[0][count($m[0]) - 1][1] + strlen($m[0][count($m[0]) - 1][0]);
        $block = implode("\n", array_map(fn (string $c): string => 'use '.$c.';', $statements));

        return substr($head, 0, $first).$block.substr($head, $last);
    }

    /**
     * The fallback when the file is not a shape patchUserModel() recognises.
     */
    protected function warnAboutUserModel(string $contents): void
    {
        $missing = [];
        foreach ($this->userModelTraits as $short => $fqn) {
            if (! str_contains($contents, $short)) {
                $missing[] = 'use '.$fqn.';';
            }
        }
        if (! str_contains($contents, 'PasskeyUser')) {
            $missing[] = 'use '.$this->userModelInterface.'; (and "implements PasskeyUser")';
        }

        if ($missing === []) {
            return;
        }

        $this->newLine();
        $this->warn('Your User model (app/Models/User.php) is missing some Leap requirements. Add:');
        foreach ($missing as $line) {
            $this->line('  '.$line);
        }
        $this->line('  ...and add the traits to the class\'s "use ...;" statement.');
    }

    /**
     * Offer to create a user that can actually open the admin panel.
     *
     * Leap's role_user migration seeds the superuser role and attaches the first existing
     * user to it — but on a fresh install there is no user yet, and the installer only
     * seeds PageSeeder, so nothing ever claims that role. Whoever runs `db:seed` later
     * gets Laravel's test@example.com without a role, which RequireRole answers with a
     * 403. So: one question at the end, and `leap:user --role` does the rest.
     */
    protected function createAdminUser(): void
    {
        // Both tables come from migrations that may have just been declined. Offering to
        // create a user against them is a question that can only end in an error.
        if (! $this->tableExists('users') || ! $this->tableExists(config('leap.table_prefix').'roles')) {
            return;
        }

        // Naming the user to create is an answer to the question, so --email skips it.
        if ($this->option('email') === null && ! $this->auto(
            'Create an admin user now?',
            true,
            'Creates the user and gives it the superuser role. Without a role /admin answers 403, so a fresh install has no way in.',
        )) {
            return;
        }

        // Laravel's own DatabaseSeeder uses this address, so defaulting to it reuses (and
        // gives a role to) an already seeded user instead of leaving a second one next to it.
        $column = config('leap.credentials')[0] ?? 'email';
        $username = $this->option('email')
            ?? ($this->option('fresh')
                ? 'test@example.com'
                : text(label: 'Which '.($column === 'email' ? 'e-mail address' : $column).'?', default: 'test@example.com', required: true));

        // $this->call(), not artisan(): a subprocess has no TTY, and leap:user asks for the
        // password. None of artisan()'s reasons apply here — leap is loaded in this process
        // and the command reads no config the installer rewrote.
        $arguments = [$column => $username, '--role' => null];

        // --fresh is an unattended install; the password prompt would hang it, and leap:user
        // falls back to a random password it prints once.
        if ($this->option('fresh')) {
            $arguments['--no-interaction'] = true;
        }

        $this->adminUserCreated = $this->call('leap:user', $arguments) === self::SUCCESS;
    }

    /**
     * Whether a table is there. Any database trouble counts as "not there": this only
     * decides whether a question is worth asking.
     */
    protected function tableExists(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Offer to run the migrations and seed the sample pages.
     */
    protected function runMigrationsAndSeed(): void
    {
        $migrated = false;

        // Yes, like every other question that decides whether the site works: the installer
        // has just written a migration whose only purpose is to run, and without it there is
        // no pages table, so no site and no /admin. --fresh already answered yes here while
        // the interactive default said no.
        if ($this->auto(
            'Run database migrations now?',
            true,
            'Runs php artisan migrate — every migration still pending, not only the template\'s. Without it there is no pages table, so no site.',
        )) {
            $migrated = true;
            // A subprocess, not $this->call(): suggestFrontendPackages() may have
            // `composer require`d packages (e.g. nickdekruijk/settings) earlier in this
            // same run. Their migrations are registered by service providers this
            // already-booted process never loaded, so an in-process migrate would leave
            // them pending. A fresh `php artisan` boots them via package discovery.
            $this->artisan(['migrate', '--force']);
        }

        // Seeding needs the tables. Asking anyway let you answer no to the migrations and
        // yes to this, and watch db:seed fail on a pages table that was never created.
        if (! $migrated && ! $this->pagesTableExists()) {
            $this->line('Skipping the sample content: the pages table is not there yet. After migrating, run');
            $this->line('  php artisan db:seed --class=Database\\Seeders\\PageSeeder');

            return;
        }

        if ($this->auto(
            'Seed the sample pages now?',
            false,
            'Fills the empty site with the sample content, so there is something to click on.',
        )) {
            // Also a subprocess: PageSeeder::seedContent() reads config('leap.content'),
            // which generateContentTypes() appended to config/leap.php earlier in this
            // same run. This process cached that config at boot (before the append), so an
            // in-process seed would see an empty registry and skip every content type. A
            // fresh `php artisan` reads the updated config.
            $this->artisan(['db:seed', '--class=Database\\Seeders\\PageSeeder', '--force']);
        }
    }

    /**
     * Run an artisan command in a fresh subprocess. Required for any step that follows a
     * mid-install `composer require`: this process booted before those packages existed,
     * so their service providers — and the migrations and publishable config they
     * register — are invisible to $this->call(). A fresh boot discovers them.
     */
    protected function artisan(array $arguments): void
    {
        $result = Process::path(base_path())
            ->forever()
            // Strip the inherited locale vars: this command booted before configureLocales()
            // rewrote APP_LOCALE in .env, and a subprocess inherits the parent's (stale) env,
            // which Dotenv then won't override. Removing them lets the child read .env fresh,
            // so content is seeded under the chosen locale rather than Laravel's default.
            ->env(['APP_LOCALE' => false, 'APP_FALLBACK_LOCALE' => false])
            ->run(array_merge([PHP_BINARY, base_path('artisan')], $arguments));

        $this->output->write($result->output());
        if (! $result->successful()) {
            $this->output->write($result->errorOutput());
        }
    }

    /**
     * Whether the pages table is already there — someone may have migrated by hand, which
     * makes seeding a fair question even when they answered no just now. Any database
     * trouble counts as "not there": this only decides whether to ask.
     */
    protected function pagesTableExists(): bool
    {
        return $this->tableExists('pages');
    }

    /**
     * Print the remaining manual steps once the template is installed.
     */
    protected function printNextSteps(): void
    {
        $this->newLine();
        $this->info('Template installed. Next steps:');
        $this->line('  • No asset build needed — SCSS/JS compile on request (no npm/Vite).');
        $this->line('  • Serve with a public/-rooted server (Herd/nginx), not `php artisan serve`.');

        if (! file_exists(public_path('storage'))) {
            $this->line('  • Run `php artisan storage:link` — without it no uploaded image resolves.');
        }

        if (! $this->adminUserCreated) {
            $this->line('  • Create an admin user: php artisan leap:user you@example.com --role');
        }

        $this->line('  • Visit /admin to manage pages, and / for the site.');
    }

    /**
     * The composer packages the frontend template relies on, as constraint => why.
     * They are kept out of leap's own "require" so existing projects are never forced
     * to pull them; the template opts in.
     *
     * minify carries a version constraint. From 4.0 its default import paths are
     * absolute and it compiles during tests, which is what the template relies on
     * instead of shipping a config of its own; on 3.x the suite would silently read
     * whatever build an earlier browser request left behind. 5.0 is where the Blade
     * directives arrive, and the copied layout calls them: on 4.x Blade does not know
     * `@minifyStylesheet` and leaves it in the page as text, so the site would render
     * without a stylesheet rather than fail.
     *
     * laravel/head is pinned to ^0.4.0 rather than left open: it is a pre-1.0 package,
     * so a 0.5 is free to rename the fluent methods the copied HeadServiceProvider and
     * PageController call. A generated project keeps the files it was given, so the bump
     * is a deliberate one, with a stub update where it needs one, never a surprise on
     * composer update.
     *
     * @return array<string, string>
     */
    protected function frontendPackages(): array
    {
        return [
            'laravel/head:^0.4.0' => 'the document <head>, Open Graph and JSON-LD',
            'nickdekruijk/minify:^5.0' => 'SCSS compilation and JS bundling',
            'nickdekruijk/settings' => 'admin-editable settings + footer',
            'nickdekruijk/vanilla-slider' => 'carousel',
            'nickdekruijk/horizontal-scroller' => 'horizontal-scroll sections',
        ];
    }

    /**
     * Which of those are not in vendor/, as the constraints `composer require` takes.
     *
     * @return array<int, string>
     */
    protected function missingFrontendPackages(): array
    {
        return array_values(array_filter(
            array_keys($this->frontendPackages()),
            fn (string $package): bool => ! is_dir(base_path('vendor/'.Str::before($package, ':'))),
        ));
    }

    /**
     * Suggest installing the packages above.
     */
    public function suggestFrontendPackages(): void
    {
        $packages = $this->frontendPackages();
        $missing = $this->missingFrontendPackages();

        if (empty($missing)) {
            return;
        }

        $this->info('The frontend template uses these packages:');
        foreach ($packages as $package => $why) {
            $this->line('  - '.$package.' ('.$why.')');
        }

        // --fresh means "yes to everything", which includes reaching out to Packagist. That
        // is right for an install and wrong for anything that has to be repeatable offline,
        // so --no-install is the way to say "the files, not the network".
        if ($this->option('no-install')) {
            $this->line('Install them with: composer require '.implode(' ', $missing));

            return;
        }

        if ($this->auto(
            'Run "composer require" for the missing packages now?',
            true,
            'The template calls these packages. Without them the frontend errors on the first page load.',
        )) {
            $command = 'composer require '.implode(' ', $missing);
            $this->info('Running: '.$command);
            passthru($command, $status);
            if ($status === 0) {
                $this->info('Publishing the settings config...');
                // Subprocesses: the providers were just installed and are not loaded in
                // this already-booted process, so an in-process vendor:publish finds
                // nothing to publish. See artisan().
                $this->artisan(['vendor:publish', '--provider=NickDeKruijk\Settings\ServiceProvider', '--no-interaction']);
            }
        } else {
            $this->line('Install later with: composer require '.implode(' ', $missing));
        }
    }

    /**
     * The page and the registered content types that do not implement App\Contracts\Content.
     *
     * A site installed before 2.6.0 has models generated without it. Nothing breaks at
     * runtime, but static analysis then reports every property the page engine reads from
     * them. Only asked once the contract itself is in the project; before that, --diff lists
     * the file as new.
     *
     * @return array<int, string>
     */
    protected function modelsWithoutContentContract(): array
    {
        $contract = 'App\\Contracts\\Content';

        if (! file_exists(base_path('app/Contracts/Content.php')) || ! interface_exists($contract)) {
            return [];
        }

        // From the file on disk, like configuredLocales(): the run may have just rewritten it.
        $config = base_path('config/leap.php');
        $content = file_exists($config) ? (include $config)['content'] ?? [] : config('leap.content', []);

        return array_values(array_filter(
            array_unique(['App\\Models\\Page', ...array_values(is_array($content) ? $content : [])]),
            fn ($class): bool => is_string($class) && class_exists($class) && ! is_subclass_of($class, $contract),
        ));
    }

    /**
     * What `composer types:check` runs. The memory limit is there because Larastan boots the
     * application and reads every model, which outgrows PHP's default 128M on a real site.
     */
    protected const TYPES_CHECK = 'phpstan analyse --memory-limit=2G';

    /**
     * Static analysis for the project: phpstan.neon at level 5 over app/, the
     * `composer types:check` script, and larastan/larastan as a dev dependency.
     *
     * The template's own code passes it without a baseline, so on a fresh install whatever
     * it reports is about code the project wrote. One question for the three, because none
     * of them does anything without the other two.
     *
     * An existing phpstan.neon is never replaced, not even under --fresh: it is where a
     * project keeps its baseline and its own paths, and losing those turns a green check
     * red. `--diff` shows how it differs from the stub.
     */
    protected function installStaticAnalysis(): void
    {
        $config = file_exists(base_path('phpstan.neon'));
        $script = $this->composerScript('types:check') !== null;
        $installed = is_dir(base_path('vendor/larastan/larastan'));

        if ($config && $script && $installed) {
            return;
        }

        if (! $config && ! $this->auto(
            'Add static analysis with Larastan?',
            true,
            'phpstan.neon at level 5 and composer types:check. The template passes it as installed, so a report is about your own code.',
        )) {
            $this->line('Add it later by running php artisan leap:template again.');

            return;
        }

        if (! $config) {
            $this->copyFile('phpstan.neon');
        }

        if (! $script) {
            $this->addComposerScript('types:check', self::TYPES_CHECK);
        }

        if ($installed) {
            return;
        }

        $require = 'composer require --dev larastan/larastan';

        // See suggestFrontendPackages(): --no-install is the files without the network.
        if ($this->option('no-install')) {
            $this->line('Install Larastan with: '.$require);

            return;
        }

        $this->info('Running: '.$require);
        passthru($require, $status);

        if ($status !== 0) {
            $this->warn('composer require failed, so composer types:check has nothing to run. Retry with: '.$require);
        }
    }

    /**
     * A script from the project's composer.json, or null when it has none (or there is no
     * composer.json at all).
     */
    protected function composerScript(string $name): ?string
    {
        $file = base_path('composer.json');
        $json = file_exists($file) ? json_decode((string) file_get_contents($file), true) : null;
        $script = is_array($json) ? ($json['scripts'][$name] ?? null) : null;

        return $script === null ? null : (is_array($script) ? implode(' && ', $script) : (string) $script);
    }

    /**
     * Add a script to the end of the "scripts" object in composer.json.
     *
     * Written into the text rather than decoded and encoded again: json_encode() would
     * reformat the whole file (every inline array spread over lines), and the diff of a
     * one line addition would be the entire file. When the file has no "scripts" object,
     * or the result would not be valid JSON, nothing is written and the line to add is
     * printed instead.
     */
    protected function addComposerScript(string $name, string $command): void
    {
        $file = base_path('composer.json');
        $entry = json_encode($name).': '.json_encode($command, JSON_UNESCAPED_SLASHES);

        if (! file_exists($file)) {
            return;
        }

        $contents = (string) file_get_contents($file);
        $updated = $this->withScript($contents, $entry);

        if ($updated === null || ($json = json_decode($updated, true)) === null || ($json['scripts'][$name] ?? null) !== $command) {
            $this->warn('Could not add the '.$name.' script to composer.json. Add it to "scripts" yourself: '.$entry);

            return;
        }

        file_put_contents($file, $updated);
        $this->info('Added composer '.$name.' to composer.json');
    }

    /**
     * The composer.json text with one more entry at the end of its "scripts" object, in the
     * indentation the file already uses, or null when there is no such object.
     */
    protected function withScript(string $contents, string $entry): ?string
    {
        if (! preg_match('/^([ \t]*)"scripts"\s*:\s*\{/m', $contents, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $keyIndent = $match[1][0];
        $open = $match[0][1] + strlen($match[0][0]) - 1;

        // Walk to the brace that closes the object, skipping whatever is inside strings
        $depth = 0;
        $inString = false;
        $close = null;
        for ($i = $open, $length = strlen($contents); $i < $length; $i++) {
            $char = $contents[$i];

            if ($inString) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '{' || $char === '[') {
                $depth++;
            } elseif (($char === '}' || $char === ']') && --$depth === 0) {
                $close = $i;
                break;
            }
        }

        if ($close === null) {
            return null;
        }

        $body = substr($contents, $open + 1, $close - $open - 1);
        $indent = preg_match('/\n([ \t]+)\S/', $body, $inner) ? $inner[1] : $keyIndent.'    ';
        $before = rtrim(substr($contents, 0, $close));
        $separator = str_ends_with($before, '{') ? '' : ',';

        return $before.$separator."\n".$indent.$entry."\n".$keyIndent.substr($contents, $close);
    }

    /**
     * Publish Laravel's own translations — validation, auth, passwords, pagination — for the
     * languages this run chose.
     *
     * installTranslations() copies the template's frontend strings (lang/nl.json); this is the
     * other half, and without it a Dutch site still rejects a form in English. Laravel ships no
     * translations of its own: `lang:publish` only writes lang/en, so laravel-lang/common is
     * where the rest comes from. It is a dev dependency on purpose — it publishes files into the
     * repository and nothing at runtime depends on it afterwards.
     *
     * Runs after installTranslations(): `lang:add` merges into an existing lang/<code>.json
     * rather than replacing it, so the template's strings survive. The other order would leave
     * copyOrReplace() asking to overwrite a file that had just been merged.
     */
    protected function installFrameworkTranslations(): void
    {
        $installed = is_dir(base_path('vendor/laravel-lang/common'));

        // English needs nothing: Laravel's own strings are already English. A locale whose
        // directory is there was published before — this is a re-run, not a second install.
        $candidates = array_values(array_filter($this->locales, fn (string $code): bool => $code !== 'en'));
        $missing = $this->localesMissingFrameworkTranslations($candidates);

        // …unless installTranslations() just put the bare stub back over a lang/<code>.json
        // that laravel-lang had merged its own keys into, which a re-run does whenever you
        // accept the overwrite. Those keys have to be merged back, and that is not a question
        // — you already answered it by saying yes to the overwrite. Only repairable with the
        // package here; without it the locale falls in with the ones that still need it.
        $stale = array_values(array_filter(
            array_diff($candidates, $missing),
            fn (string $code): bool => $this->langJsonIsBareStub($code),
        ));

        if ($installed) {
            $repair = $stale;
        } else {
            $missing = array_values(array_unique(array_merge($missing, $stale)));
            $repair = [];
        }

        if (empty($missing) && empty($repair)) {
            return;
        }

        $require = 'composer require --dev laravel-lang/common';
        $add = 'php artisan lang:add '.implode(' ', array_merge($missing, $repair));

        if (empty($missing)) {
            if ($this->option('no-install')) {
                $this->line('Merge Laravel\'s own translations back with: '.$add);

                return;
            }

            $this->info('Restoring Laravel\'s own translations in lang/'.implode('.json, lang/', $repair).'.json');
            $this->artisan(array_merge(['lang:add'], $repair));

            return;
        }

        // See suggestFrontendPackages(): --no-install is how you ask for the files without the
        // network, which a repeatable test run needs and an install does not.
        if ($this->option('no-install')) {
            $this->line('Install Laravel\'s own translations with: '.($installed ? $add : $require.' && '.$add));

            return;
        }

        if (! $this->auto(
            'Install Laravel\'s own translations (validation, auth) for '.implode(', ', $missing).'?',
            true,
            'laravel-lang/common publishes lang/'.$missing[0].'/*.php. Without it form errors and password mails stay English.',
        )) {
            $this->line('Install later with: '.($installed ? $add : $require.' && '.$add));

            return;
        }

        if (! $installed) {
            $this->info('Running: '.$require);
            passthru($require, $status);

            if ($status !== 0) {
                $this->warn('composer require failed — Laravel\'s own strings stay English. Retry with: '.$require.' && '.$add);

                return;
            }
        }

        // A subprocess, like the vendor:publish above it: the package was installed a moment ago
        // and its service provider — which is what registers lang:add — was never loaded here.
        // Passing the locales as arguments also keeps the command from asking anything. A code
        // laravel-lang does not know throws, and artisan() prints that without failing the run,
        // so the language simply stays English.
        $this->artisan(array_merge(['lang:add'], $missing, $repair));
    }

    /**
     * Which locales have no lang/<code>/ — so Laravel's own strings are still English there.
     * English is never among them: those strings already are English.
     *
     * Defaults to the locales the project is configured for, which is what --diff has to go
     * on; an install passes the ones it just picked, since leap.locales is written in the
     * same run and the booted config may still hold the old value.
     *
     * @param  array<int, string>|null  $locales
     * @return array<int, string>
     */
    protected function localesMissingFrameworkTranslations(?array $locales = null): array
    {
        $locales ??= $this->configuredLocales();

        return array_values(array_filter(
            $locales,
            fn (string $code): bool => $code !== 'en' && ! is_dir(base_path('lang/'.$code)),
        ));
    }

    /**
     * The locale codes this project serves: the keys of leap.locales, or the app locale on
     * its own when the site is monolingual (leap.locales is null then).
     *
     * @return array<int, string>
     */
    protected function configuredLocales(): array
    {
        // From the file on disk rather than config(), like every other step that reads a
        // config the install may have rewritten in this very run — see missingGitignoreRules().
        $config = base_path('config/leap.php');
        $locales = file_exists($config) ? (include $config)['locales'] ?? null : config('leap.locales');

        return is_array($locales) && $locales !== []
            ? array_map('strval', array_keys($locales))
            : [config('app.locale', 'en')];
    }

    /**
     * Whether lang/<code>.json is byte-for-byte the template's stub — so it holds the frontend
     * strings and nothing else. True right after a copy, and true for a language laravel-lang
     * never merged into; either way the framework's strings are not in there.
     */
    protected function langJsonIsBareStub(string $code): bool
    {
        $stub = __DIR__.'/../../stubs/template/lang/'.$code.'.json';
        $installed = base_path('lang/'.$code.'.json');

        return file_exists($stub)
            && file_exists($installed)
            && sha1_file($stub) === sha1_file($installed);
    }
}
