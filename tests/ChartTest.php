<?php

declare(strict_types=1);

namespace FrontendForms\Tests\Unit;

use FrontendForms\Chart;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

use function ProcessWire\wire;

/**
 * Unit tests for FrontendForms\Chart
 */
final class ChartTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // every test starts with scripts that were not added yet
        (new ReflectionProperty(Chart::class, 'assetsLoaded'))->setValue(null, false);
        foreach (wire('config')->scripts as $script) {
            if (str_contains($script, 'chart')) {
                wire('config')->scripts->remove($script);
            }
        }
    }

    private function sampleChart(): Chart
    {
        return (new Chart('bar'))
            ->setTitle('Registrations per day')
            ->setLabels(['12.12.', '13.12.', '14.12.'])
            ->addDataset('Registrations', [34, 21, 18], ['backgroundColor' => '#0d9488'])
            ->addDataset('Total', [34, 55, 73], ['type' => 'line', 'borderColor' => '#4f46e5']);
    }

    /**
     * Decode the configuration from the data-ff-chart attribute of the rendered markup
     */
    private function configFromMarkup(string $html): array
    {
        $this->assertSame(1, preg_match_all('/<canvas\b[^>]*\bdata-ff-chart="([^"]*)"/', $html, $m));
        return json_decode(html_entity_decode($m[1][0], ENT_QUOTES, 'UTF-8'), true, 512, JSON_THROW_ON_ERROR);
    }

    // --- configuration ---

    public function testConfigContainsTypeLabelsDatasetsAndDefaults(): void
    {
        $config = $this->sampleChart()->getConfig();

        $this->assertSame('bar', $config['type']);
        $this->assertSame(['12.12.', '13.12.', '14.12.'], $config['data']['labels']);
        $this->assertCount(2, $config['data']['datasets']);
        $this->assertSame(['backgroundColor' => '#0d9488', 'label' => 'Registrations', 'data' => [34, 21, 18]],
            $config['data']['datasets'][0]);
        $this->assertSame('line', $config['data']['datasets'][1]['type']);
        $this->assertSame('#4f46e5', $config['data']['datasets'][1]['borderColor']);

        $this->assertTrue($config['options']['responsive']);
        $this->assertFalse($config['options']['maintainAspectRatio']);
        $this->assertSame(['display' => true, 'text' => 'Registrations per day'], $config['options']['plugins']['title']);
    }

    public function testLegendOnlyWithMoreThanOneDataset(): void
    {
        $this->assertTrue($this->sampleChart()->getConfig()['options']['plugins']['legend']['display']);

        $single = (new Chart())->setLabels(['a'])->addDataset('A', [1]);
        $this->assertFalse($single->getConfig()['options']['plugins']['legend']['display']);
    }

    public function testPieChartAlwaysShowsLegendAndHasNoScales(): void
    {
        $config = (new Chart('pie'))->setLabels(['a', 'b'])->addDataset('A', [1, 2])
            ->setAxisTitles('x', 'y')->setIntegerSteps()->getConfig();

        $this->assertTrue($config['options']['plugins']['legend']['display']);
        $this->assertArrayNotHasKey('scales', $config['options']);
    }

    public function testUnknownTypeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Chart('radar3d');
    }

    public function testStackedIntegerStepsAndAxisTitles(): void
    {
        $scales = $this->sampleChart()->setStacked()->setIntegerSteps()->setAxisTitles('Day', 'Count')
            ->getConfig()['options']['scales'];

        $this->assertTrue($scales['x']['stacked']);
        $this->assertTrue($scales['y']['stacked']);
        $this->assertTrue($scales['y']['beginAtZero']);
        $this->assertSame(0, $scales['y']['ticks']['precision']);
        $this->assertSame(['display' => true, 'text' => 'Day'], $scales['x']['title']);
        $this->assertSame(['display' => true, 'text' => 'Count'], $scales['y']['title']);
    }

    public function testIntegerStepsUseTheValueAxisOfHorizontalBars(): void
    {
        $scales = (new Chart())->setOptions(['indexAxis' => 'y'])->setIntegerSteps()->getConfig()['options']['scales'];

        $this->assertSame(0, $scales['x']['ticks']['precision']);
        $this->assertArrayNotHasKey('y', $scales);
    }

    public function testSetOptionsOverwritesDefaultsRecursively(): void
    {
        $options = $this->sampleChart()
            ->setIntegerSteps()
            ->setOptions(['indexAxis' => 'x', 'plugins' => ['legend' => ['position' => 'bottom']]])
            ->setOptions(['maintainAspectRatio' => true, 'scales' => ['y' => ['ticks' => ['precision' => 2]]]])
            ->getConfig()['options'];

        $this->assertTrue($options['maintainAspectRatio']);
        $this->assertSame('bottom', $options['plugins']['legend']['position']);
        $this->assertTrue($options['plugins']['legend']['display']); // default kept
        $this->assertSame(2, $options['scales']['y']['ticks']['precision']);
        $this->assertTrue($options['scales']['y']['beginAtZero']); // default kept
        $this->assertSame('x', $options['indexAxis']);
    }

    // --- rendering ---

    public function testRenderContainsOneCanvasWithTheConfigAsJson(): void
    {
        $chart = $this->sampleChart()->setHeight(280);
        $html = $chart->render();

        $this->assertSame($chart->getConfig(), $this->configFromMarkup($html));
        $this->assertStringContainsString('height:280px', $html);
        $this->assertStringContainsString('role="img"', $html);
        $this->assertStringContainsString('aria-label="Registrations per day"', $html);
    }

    public function testRenderContainsNoScript(): void
    {
        $html = $this->sampleChart()->setDataTable()->render();

        $this->assertStringNotContainsStringIgnoringCase('<script', $html);
    }

    public function testQuotesAndTagsInLabelsAreEscaped(): void
    {
        $chart = (new Chart())
            ->setTitle('Title "with" <b>tags</b>')
            ->setLabels(['"quoted"', '<img src=x onerror=alert(1)>'])
            ->addDataset('</canvas><script>alert(1)</script>', [1, 2])
            ->setDataTable();
        $html = $chart->render();

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertSame(1, substr_count($html, '</canvas>'));
        // the values survive the round trip unchanged
        $config = $this->configFromMarkup($html);
        $this->assertSame(['"quoted"', '<img src=x onerror=alert(1)>'], $config['data']['labels']);
        $this->assertSame('Title "with" <b>tags</b>', $config['options']['plugins']['title']['text']);
    }

    public function testChartsWithoutIdGetDifferentIds(): void
    {
        $first = new Chart();
        $second = new Chart();

        $this->assertMatchesRegularExpression('/^ff-chart-\d+$/', $first->getId());
        $this->assertNotSame($first->getId(), $second->getId());
        $this->assertStringContainsString('id="' . $first->getId() . '"', $first->render());
        $this->assertStringContainsString('id="' . $second->getId() . '"', $second->render());
    }

    public function testCustomIdIsUsed(): void
    {
        $this->assertStringContainsString('id="questions"', (new Chart())->setId('questions')->render());
    }

    public function testDataTableContainsEveryValue(): void
    {
        $html = $this->sampleChart()->setDataTable()->render();

        $this->assertStringContainsString('<details class="ff-chart-data">', $html);
        $table = substr($html, strpos($html, '<details'));
        foreach (['12.12.', '13.12.', '14.12.', 'Registrations', 'Total', '34', '21', '18', '55', '73'] as $value) {
            $this->assertStringContainsString('>' . $value . '<', $table, $value);
        }
        $this->assertSame(3, substr_count($table, '<th scope="row">'));
    }

    public function testNoDataTableByDefault(): void
    {
        $this->assertStringNotContainsString('<details', $this->sampleChart()->render());
    }

    // --- scripts ---

    public function testRenderAddsScriptsOnceAndInTheRightOrder(): void
    {
        $this->sampleChart()->render();
        $this->sampleChart()->render();
        Chart::loadAssets();

        $scripts = array_values(array_filter(iterator_to_array(wire('config')->scripts),
            fn ($s) => str_contains($s, 'chart')));

        $this->assertCount(2, $scripts);
        $this->assertStringContainsString('assets/js/chart.umd.min.js?v=', $scripts[0]);
        $this->assertStringContainsString('assets/js/frontendforms-charts.js?v=', $scripts[1]);
        foreach ($scripts as $script) {
            $this->assertStringNotContainsString('cdn.jsdelivr.net', $script);
        }
    }

    public function testScriptsAreNotLoadedWithoutChart(): void
    {
        new Chart();
        (new Chart())->getConfig();

        $scripts = array_filter(iterator_to_array(wire('config')->scripts),
            fn ($s) => str_contains($s, 'chart.umd.min.js'));
        $this->assertSame([], $scripts);
    }

    public function testShippedChartJsIsVersion4(): void
    {
        $file = dirname(__DIR__) . '/assets/js/chart.umd.min.js';
        $this->assertFileExists($file);
        $this->assertMatchesRegularExpression('/Chart\.js v4\.\d+\.\d+/', (string) file_get_contents($file, false, null, 0, 200));
        $this->assertFileExists(dirname(__DIR__) . '/licenses/MIT-chartjs.txt');
    }
}
