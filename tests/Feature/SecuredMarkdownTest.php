<?php

namespace NickDeKruijk\LeapTemplate\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use NickDeKruijk\LeapTemplate\Commands\TemplateCommand;
use NickDeKruijk\LeapTemplate\Tests\Concerns\BuildsTempApp;
use NickDeKruijk\LeapTemplate\Tests\TestCase;

/**
 * A Markdown mail writes {{ $name }} into Markdown, and Blade escapes HTML, not Markdown,
 * so a name typed into a public form can become a link in a mail sent as the site. The
 * installer turns on Markdown::withSecuredEncoding() in AppServiceProvider, and --diff
 * says when it is off, or on but on a Laravel that does not honour it yet.
 */
class SecuredMarkdownTest extends TestCase
{
    use BuildsTempApp;

    /**
     * AppServiceProvider verbatim from a fresh Laravel app.
     */
    private const SKELETON = <<<'PHP'
        <?php

        namespace App\Providers;

        use Illuminate\Support\ServiceProvider;

        class AppServiceProvider extends ServiceProvider
        {
            /**
             * Register any application services.
             */
            public function register(): void
            {
                //
            }

            /**
             * Bootstrap any application services.
             */
            public function boot(): void
            {
                //
            }
        }

        PHP;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTempApp();
        mkdir($this->temp.'/app/Providers', 0777, true);

        // An address of its own, so the installer has nothing to ask about it (VisitedAddressTest)
        config(['filesystems.disks.public.url' => '/storage']);
    }

    protected function tearDown(): void
    {
        $this->removeTempApp();

        parent::tearDown();
    }

    private function provider(): string
    {
        return (string) file_get_contents($this->temp.'/app/Providers/AppServiceProvider.php');
    }

    /**
     * Run the installer with every other question declined.
     */
    private function install(?string $escape): void
    {
        $run = $this->artisan('leap:template', ['--models' => '', '--locales' => 'nl', '--no-install' => true])
            ->expectsConfirmation('Copy the page tree?', 'no');

        if ($escape !== null) {
            $run->expectsConfirmation('Escape form input in Markdown mail?', $escape);
        }

        $run->expectsConfirmation('Copy PageSeeder?', 'no')
            ->expectsConfirmation('Copy TinyMCE editor stylesheet?', 'no')
            ->expectsConfirmation('Link public/storage to storage/app/public?', 'no')
            ->expectsConfirmation('Copy the starter tests?', 'no')
            ->expectsConfirmation('Add sitemap.xml route?', 'no')
            ->expectsConfirmation('Serve / from the page tree?', 'no')
            ->expectsConfirmation('Add the shared tag filter?', 'no')
            ->expectsConfirmation('Copy Nederlands translations?', 'no')
            ->expectsConfirmation('Add the Leap traits to your User model?', 'no')
            ->expectsConfirmation('Add static analysis with Larastan?', 'no')
            ->expectsConfirmation('Run database migrations now?', 'no')
            ->assertExitCode(0);
    }

    /**
     * The patch on its own, without the installer around it.
     */
    private function patched(string $contents): ?string
    {
        return (fn (string $contents): ?string => $this->patchedAppServiceProvider($contents))
            ->call(new TemplateCommand, $contents);
    }

    private function assertValidPhp(string $code): void
    {
        $file = tempnam(sys_get_temp_dir(), 'leap-template').'.php';
        file_put_contents($file, $code);
        exec('php -l '.escapeshellarg($file).' 2>&1', $output, $status);
        unlink($file);

        $this->assertSame(0, $status, 'AppServiceProvider is not valid PHP: '.implode("\n", $output));
    }

    public function test_the_installer_turns_it_on_in_a_fresh_provider(): void
    {
        file_put_contents($this->temp.'/app/Providers/AppServiceProvider.php', self::SKELETON);

        $this->install('yes');

        $provider = $this->provider();
        $this->assertStringContainsString("use Illuminate\\Mail\\Markdown;\nuse Illuminate\\Support\\ServiceProvider;", $provider);
        $this->assertStringContainsString("Markdown::withSecuredEncoding();\n    }\n}", $provider);
        // The placeholder of boot() goes, the one of register() stays.
        $this->assertSame(1, substr_count($provider, "        //\n"));
        $this->assertValidPhp($provider);
    }

    public function test_declining_leaves_the_provider_alone(): void
    {
        file_put_contents($this->temp.'/app/Providers/AppServiceProvider.php', self::SKELETON);

        $this->install('no');

        $this->assertSame(self::SKELETON, $this->provider());
    }

    public function test_a_provider_that_has_it_is_not_asked_about(): void
    {
        $secured = $this->patched(self::SKELETON);
        file_put_contents($this->temp.'/app/Providers/AppServiceProvider.php', $secured);

        $this->install(null);

        $this->assertSame($secured, $this->provider());
    }

    public function test_no_provider_no_question(): void
    {
        $this->install(null);

        $this->assertFileDoesNotExist($this->temp.'/app/Providers/AppServiceProvider.php');
    }

    public function test_it_goes_first_in_a_boot_that_already_has_code(): void
    {
        $patched = $this->patched(str_replace(
            "    public function boot(): void\n    {\n        //\n    }",
            "    public function boot(): void\n    {\n        Model::preventLazyLoading();\n    }",
            "<?php\n\nnamespace App\\Providers;\n\nuse Illuminate\\Database\\Eloquent\\Model;\nuse Illuminate\\Support\\ServiceProvider;\n\nclass AppServiceProvider extends ServiceProvider\n{\n    public function boot(): void\n    {\n        //\n    }\n}\n",
        ));

        $this->assertStringContainsString("use Illuminate\\Database\\Eloquent\\Model;\nuse Illuminate\\Mail\\Markdown;\nuse Illuminate\\Support\\ServiceProvider;", $patched);
        $this->assertMatchesRegularExpression('/Markdown::withSecuredEncoding\(\);\n\n        Model::preventLazyLoading\(\);/', $patched);
        $this->assertValidPhp($patched);
    }

    public function test_another_markdown_class_is_not_shadowed(): void
    {
        $patched = $this->patched(str_replace(
            'use Illuminate\Support\ServiceProvider;',
            "use App\\Support\\Markdown;\nuse Illuminate\\Support\\ServiceProvider;",
            self::SKELETON,
        ));

        $this->assertStringNotContainsString('use Illuminate\Mail\Markdown;', $patched);
        $this->assertStringContainsString('\Illuminate\Mail\Markdown::withSecuredEncoding();', $patched);
        $this->assertValidPhp($patched);
    }

    public function test_a_provider_without_boot_is_not_guessed_at(): void
    {
        $this->assertNull($this->patched("<?php\n\nnamespace App\\Providers;\n\nclass AppServiceProvider {}\n"));
    }

    public function test_the_version_it_needs(): void
    {
        $this->assertFalse(TemplateCommand::securedMarkdownWorksOn('13.43.0'));
        $this->assertFalse(TemplateCommand::securedMarkdownWorksOn('13.44.0'));
        $this->assertTrue(TemplateCommand::securedMarkdownWorksOn('13.44.1'));
        $this->assertTrue(TemplateCommand::securedMarkdownWorksOn('13.45.0'));
        $this->assertTrue(TemplateCommand::securedMarkdownWorksOn('14.0.0'));
    }

    public function test_diff_reports_it_off_and_on(): void
    {
        $diff = function (): string {
            $this->assertSame(0, Artisan::call('leap:template', ['--diff' => true]));

            return Artisan::output();
        };

        $this->assertStringNotContainsString('Markdown mail escaping', $diff(), 'No provider, nothing to say.');

        file_put_contents($this->temp.'/app/Providers/AppServiceProvider.php', self::SKELETON);
        $output = $diff();
        $this->assertStringContainsString('✗ Markdown mail escaping', $output);
        $this->assertStringNotContainsString('for that escaping', $output, 'The version only matters once it is on.');

        file_put_contents($this->temp.'/app/Providers/AppServiceProvider.php', $this->patched(self::SKELETON));
        $output = $diff();
        $this->assertStringContainsString('✓ Markdown mail escaping', $output);
        $mark = TemplateCommand::securedMarkdownWorksOn(app()->version()) ? '✓' : '✗';
        $this->assertStringContainsString($mark.' Laravel 13.44.1 or later for that escaping', $output);
    }
}
