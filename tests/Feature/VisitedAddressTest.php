<?php

namespace NickDeKruijk\LeapTemplate\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use NickDeKruijk\LeapTemplate\Commands\TemplateCommand;
use NickDeKruijk\LeapTemplate\Tests\Concerns\BuildsTempApp;
use NickDeKruijk\LeapTemplate\Tests\TestCase;

/**
 * An svg is not resized, so it comes from the address of its disk, and Laravel builds that
 * from APP_URL. On a test address, with APP_URL already on the domain the site will launch
 * on, every svg was a 404. The installer lets the disk follow the request instead.
 */
class VisitedAddressTest extends TestCase
{
    use BuildsTempApp;

    private const QUESTION = 'Serve files from the address the site is visited at?';

    private const LINE = "config(['filesystems.disks.public.url' => url('storage')]);";

    /**
     * The parts of a fresh AppServiceProvider that matter here.
     */
    private const SKELETON = <<<'PHP'
        <?php

        namespace App\Providers;

        use Illuminate\Support\ServiceProvider;

        class AppServiceProvider extends ServiceProvider
        {
            public function register(): void
            {
                //
            }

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

        config([
            'app.url' => 'https://launch.example',
            'filesystems.disks.public.driver' => 'local',
            'filesystems.disks.public.url' => 'https://launch.example/storage',
        ]);
    }

    protected function tearDown(): void
    {
        $this->removeTempApp();

        parent::tearDown();
    }

    private function path(): string
    {
        return $this->temp.'/app/Providers/AppServiceProvider.php';
    }

    /**
     * Run the installer with every other question declined. Null when it should not ask.
     */
    private function install(?string $answer): void
    {
        $run = $this->artisan('leap:template', ['--models' => '', '--locales' => 'nl', '--no-install' => true])
            ->expectsConfirmation('Copy the page tree?', 'no');

        if ($answer !== null) {
            $run->expectsConfirmation(self::QUESTION, $answer);
        }

        $run->expectsConfirmation('Escape form input in Markdown mail?', 'no')
            ->expectsConfirmation('Copy PageSeeder?', 'no')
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

    private function patched(string $contents): ?string
    {
        return (fn (string $contents): ?string => $this->patchedForVisitedAddress($contents))
            ->call(new TemplateCommand, $contents);
    }

    private function diff(): string
    {
        $this->assertSame(0, Artisan::call('leap:template', ['--diff' => true]));

        return Artisan::output();
    }

    /**
     * Boots the provider the installer wrote, under a name of its own.
     */
    public function test_a_file_follows_the_request_once_it_is_installed(): void
    {
        file_put_contents($this->path(), self::SKELETON);

        $this->install('yes');

        $provider = (string) file_get_contents($this->path());
        $this->assertStringContainsString(self::LINE."\n    }\n}", $provider);
        $this->assertSame(1, substr_count($provider, "        //\n"), 'The placeholder of register() stays.');

        $class = 'Installed'.uniqid();
        file_put_contents($file = $this->temp.'/'.$class.'.php', str_replace('class AppServiceProvider', 'class '.$class, $provider));
        require $file;

        URL::setRequest(Request::create('https://preview.example/about'));
        Storage::forgetDisk('public');
        $this->assertSame('https://launch.example/storage/logo.svg', Storage::disk('public')->url('logo.svg'));

        /** @var ServiceProvider $installed */
        $installed = new ('App\\Providers\\'.$class)($this->app);
        Storage::forgetDisk('public');
        $installed->boot();

        $this->assertSame('https://preview.example/storage/logo.svg', Storage::disk('public')->url('logo.svg'));
    }

    public function test_declining_leaves_the_provider_alone(): void
    {
        file_put_contents($this->path(), self::SKELETON);

        $this->install('no');

        $this->assertSame(self::SKELETON, file_get_contents($this->path()));
    }

    public function test_a_provider_that_has_it_is_not_asked_about(): void
    {
        file_put_contents($this->path(), $patched = $this->patched(self::SKELETON));

        $this->install(null);

        $this->assertSame($patched, file_get_contents($this->path()));
    }

    public function test_a_disk_with_an_address_of_its_own_is_left_alone(): void
    {
        file_put_contents($this->path(), self::SKELETON);
        config(['filesystems.disks.public.url' => 'https://cdn.example/files']);

        $this->install(null);

        $this->assertSame(self::SKELETON, file_get_contents($this->path()));
        $this->assertStringNotContainsString('files follow the visited address', $this->diff());
    }

    public function test_a_provider_without_boot_is_not_guessed_at(): void
    {
        $this->assertNull($this->patched("<?php\n\nnamespace App\\Providers;\n\nclass AppServiceProvider {}\n"));
    }

    public function test_diff_reports_it_off_and_on(): void
    {
        $this->assertStringNotContainsString('files follow the visited address', $this->diff(), 'No provider, nothing to say.');

        file_put_contents($this->path(), self::SKELETON);
        $this->assertStringContainsString('✗ files follow the visited address', $this->diff());

        file_put_contents($this->path(), $this->patched(self::SKELETON));
        $this->assertStringContainsString('✓ files follow the visited address', $this->diff());
    }
}
