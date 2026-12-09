<?php

namespace NickDeKruijk\LeapTemplate\Tests\Feature;

use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Artisan;
use NickDeKruijk\LeapTemplate\Commands\TemplateCommand;
use NickDeKruijk\LeapTemplate\Tests\Concerns\BuildsTempApp;
use NickDeKruijk\LeapTemplate\Tests\TestCase;
use ReflectionMethod;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Every image the template renders is an <x-leap::responsive-image>, which hands out the
 * original at full size while leap.images is off. A config published before Leap had
 * images has no section to flip, so the installer left it off, and --diff read the same
 * missing text as "nothing to do" and gave it a tick.
 */
class ImagesConfigTest extends TestCase
{
    use BuildsTempApp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTempApp();
    }

    protected function tearDown(): void
    {
        $this->removeTempApp();

        parent::tearDown();
    }

    private function config(): string
    {
        return $this->temp.'/config/leap.php';
    }

    /**
     * The published config as it was before Leap had images: the same file with the
     * section, banner and all, cut out.
     */
    private function withoutImagesSection(): void
    {
        $contents = (string) file_get_contents($this->config());

        $start = strrpos(substr($contents, 0, strpos($contents, "'images' => [")), '/*');
        $end = strpos($contents, "\n    ],\n", strpos($contents, "'images' => [")) + strlen("\n    ],\n");

        file_put_contents($this->config(), substr($contents, 0, $start).ltrim(substr($contents, $end)));

        $this->assertArrayNotHasKey('images', include $this->config());
    }

    private function enableImages(): string
    {
        $output = new BufferedOutput;

        $command = new TemplateCommand;
        $command->setLaravel($this->app);
        $command->setOutput(new OutputStyle(new ArrayInput([]), $output));

        (new ReflectionMethod($command, 'enableImages'))->invoke($command);

        return $output->fetch();
    }

    private function diff(): string
    {
        $this->assertSame(0, Artisan::call('leap:template', ['--diff' => true]));

        return Artisan::output();
    }

    public function test_a_config_without_an_images_section_gets_one_that_turns_it_on(): void
    {
        $this->withoutImagesSection();

        $this->enableImages();

        $this->assertSame(['enabled' => true], (include $this->config())['images']);
    }

    public function test_a_second_run_adds_no_second_section(): void
    {
        $this->withoutImagesSection();

        $this->enableImages();
        $this->enableImages();

        $this->assertSame(1, substr_count((string) file_get_contents($this->config()), "'images' => ["));
    }

    public function test_a_section_that_is_off_is_turned_on(): void
    {
        $this->assertFalse((include $this->config())['images']['enabled']);

        $this->enableImages();

        $images = (include $this->config())['images'];
        $this->assertTrue($images['enabled']);
        // Flipped in place, the rest of the section is still there.
        $this->assertSame('img', $images['route']);
    }

    public function test_imageresize_still_installed_is_named_by_the_installer(): void
    {
        file_put_contents($this->temp.'/composer.json', json_encode(['require' => ['nickdekruijk/imageresize' => '^2.0']]));

        $this->assertStringContainsString('nickdekruijk/imageresize is still installed', $this->enableImages());
    }

    /**
     * --diff asks the running config, not the file. Here the file has no section at all,
     * which is what was read as "already on".
     */
    public function test_diff_reports_images_that_are_off_without_a_section(): void
    {
        $this->withoutImagesSection();
        config(['leap.images.enabled' => false]);

        $output = $this->diff();

        $this->assertStringContainsString('✗ leap.images', $output);
        $this->assertStringNotContainsString('✓ leap.images', $output);
    }

    public function test_diff_reports_images_that_are_off_in_the_section(): void
    {
        config(['leap.images.enabled' => false]);

        $this->assertStringContainsString('✗ leap.images', $this->diff());
    }

    public function test_diff_ticks_images_that_are_on(): void
    {
        $this->withoutImagesSection();
        config(['leap.images.enabled' => true]);

        $this->assertStringContainsString('✓ leap.images', $this->diff());
    }

    public function test_diff_names_imageresize_while_it_is_installed(): void
    {
        $this->assertStringNotContainsString('imageresize', $this->diff());

        file_put_contents($this->temp.'/composer.json', json_encode(['require' => ['nickdekruijk/imageresize' => '^2.0']]));

        $this->assertStringContainsString('✗ nickdekruijk/imageresize', $this->diff());
    }
}
