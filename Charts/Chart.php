<?php
declare(strict_types=1);

namespace FrontendForms;

/*
 * Class for creating charts with Chart.js (shipped locally with FrontendForms)
 * Can be used by every module, fe for statistics inside the backend
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: Chart.php
 * Created: 15.12.2026
 *
 * Usage:
 *
 * $chart = new \FrontendForms\Chart('bar');
 * $chart->setTitle('Registrations per day')
 *     ->setLabels(['12.12.', '13.12.', '14.12.'])
 *     ->addDataset('Registrations', [34, 21, 18], ['backgroundColor' => '#0d9488'])
 *     ->setIntegerSteps()
 *     ->setHeight(280)
 *     ->setDataTable();
 * echo $chart->render();
 *
 * No inline JavaScript is written: the whole Chart.js configuration is stored as JSON inside the
 * data-ff-chart attribute of the canvas and initialized by assets/js/frontendforms-charts.js.
 * Markup loaded via Ajax only needs a call of FrontendFormsCharts.init(container) afterwards.
 */

use InvalidArgumentException;
use ProcessWire\Wire;

class Chart extends Wire
{

    public const TYPES = ['bar', 'line', 'pie', 'doughnut'];

    protected static int $counter = 0; // counter for automatically created canvas ids
    protected static bool $assetsLoaded = false; // scripts were already added to $config->scripts

    protected string $type;
    protected string $id = '';
    protected string $title = '';
    protected array $labels = [];
    protected array $datasets = [];
    protected string $xTitle = '';
    protected string $yTitle = '';
    protected bool $stacked = false;
    protected bool $integerSteps = false;
    protected int $height = 300;
    protected array $options = [];
    protected bool $dataTable = false;

    /**
     * @param string $type - bar, line, pie or doughnut
     */
    public function __construct(string $type = 'bar')
    {
        parent::__construct();
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(sprintf('Chart type "%s" is not supported. Use one of: %s',
                $type, implode(', ', self::TYPES)));
        }
        $this->type = $type;
    }

    /**
     * Set a custom id for the canvas element
     * Without a custom id, the ids ff-chart-1, ff-chart-2,... will be used
     * @param string $id
     * @return $this
     */
    public function setId(string $id): self
    {
        $this->id = $id;
        return $this;
    }

    /**
     * Get the id of the canvas element (creates the automatic id on the first call)
     * @return string
     */
    public function getId(): string
    {
        if ($this->id === '') {
            $this->id = 'ff-chart-' . ++self::$counter;
        }
        return $this->id;
    }

    /**
     * Set the title above the chart (also used as aria-label of the canvas)
     * @param string $title
     * @return $this
     */
    public function setTitle(string $title): self
    {
        $this->title = $title;
        return $this;
    }

    /**
     * Set the labels of the x-axis (bar, line) or of the segments (pie, doughnut)
     * @param array $labels
     * @return $this
     */
    public function setLabels(array $labels): self
    {
        $this->labels = array_values(array_map('strval', $labels));
        return $this;
    }

    /**
     * Add a data series
     * @param string $label - name of the series (shown in the legend and the data table)
     * @param array $data - the values in the order of the labels
     * @param array $options - additional Chart.js dataset options, fe backgroundColor, borderColor,
     * type (for mixed charts) or stack
     * @return $this
     */
    public function addDataset(string $label, array $data, array $options = []): self
    {
        $this->datasets[] = array_merge($options, [
            'label' => $label,
            'data' => array_values($data),
        ]);
        return $this;
    }

    /**
     * Set the titles of the axes (only bar and line charts)
     * @param string $x
     * @param string $y
     * @return $this
     */
    public function setAxisTitles(string $x, string $y): self
    {
        $this->xTitle = $x;
        $this->yTitle = $y;
        return $this;
    }

    /**
     * Stack the bars (only bar and line charts)
     * @param bool $stacked
     * @return $this
     */
    public function setStacked(bool $stacked = true): self
    {
        $this->stacked = $stacked;
        return $this;
    }

    /**
     * Show only integers on the value axis and start it at 0 - fe for counts
     * @param bool $on
     * @return $this
     */
    public function setIntegerSteps(bool $on = true): self
    {
        $this->integerSteps = $on;
        return $this;
    }

    /**
     * Set the height of the chart container in px (the width is always 100%)
     * @param int $px
     * @return $this
     */
    public function setHeight(int $px): self
    {
        $this->height = max(50, $px);
        return $this;
    }

    /**
     * Add Chart.js options - they will be merged recursively with the default options
     * and overwrite them, fe ['indexAxis' => 'y'] for horizontal bars
     * @param array $options
     * @return $this
     */
    public function setOptions(array $options): self
    {
        $this->options = array_replace_recursive($this->options, $options);
        return $this;
    }

    /**
     * Show an expandable table with all values under the chart (accessibility)
     * @param bool $on
     * @return $this
     */
    public function setDataTable(bool $on = true): self
    {
        $this->dataTable = $on;
        return $this;
    }

    /**
     * Get the complete Chart.js configuration
     * @return array
     */
    public function getConfig(): array
    {
        $hasAxes = in_array($this->type, ['bar', 'line'], true);

        $options = [
            'responsive' => true,
            'maintainAspectRatio' => false, // the height comes from the container
            'plugins' => [
                'legend' => [
                    // pie and doughnut charts need the legend for the segments
                    'display' => count($this->datasets) > 1 || !$hasAxes,
                ],
            ],
        ];

        if ($this->title !== '') {
            $options['plugins']['title'] = ['display' => true, 'text' => $this->title];
        }

        if ($hasAxes) {
            $scales = [];
            if ($this->xTitle !== '') {
                $scales['x']['title'] = ['display' => true, 'text' => $this->xTitle];
            }
            if ($this->yTitle !== '') {
                $scales['y']['title'] = ['display' => true, 'text' => $this->yTitle];
            }
            if ($this->stacked) {
                $scales['x']['stacked'] = true;
                $scales['y']['stacked'] = true;
            }
            if ($this->integerSteps) {
                // horizontal bars (indexAxis y) have their values on the x-axis
                $valueAxis = (($this->options['indexAxis'] ?? 'x') === 'y') ? 'x' : 'y';
                $scales[$valueAxis]['beginAtZero'] = true;
                $scales[$valueAxis]['ticks']['precision'] = 0;
            }
            if ($scales) {
                $options['scales'] = $scales;
            }
        }

        return [
            'type' => $this->type,
            'data' => [
                'labels' => $this->labels,
                'datasets' => $this->datasets,
            ],
            'options' => array_replace_recursive($options, $this->options),
        ];
    }

    /**
     * Render the chart: container, canvas with the configuration as JSON and optionally the data table
     * Adds the needed scripts to $config->scripts
     * @return string
     */
    public function render(): string
    {
        self::loadAssets();

        $json = json_encode($this->getConfig(),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);

        $attributes = [
            'id' => $this->getId(),
            'role' => 'img',
        ];
        if ($this->title !== '') {
            $attributes['aria-label'] = $this->title;
        }
        $attributes['data-ff-chart'] = $json;

        $attr = '';
        foreach ($attributes as $name => $value) {
            $attr .= ' ' . $name . '="' . self::escape($value) . '"';
        }

        $out = '<div class="ff-chart" style="position:relative;width:100%;height:' . $this->height . 'px">';
        $out .= '<canvas' . $attr . '></canvas>';
        $out .= '</div>';

        if ($this->dataTable) {
            $out .= $this->renderDataTable();
        }
        return $out;
    }

    /**
     * Render the table with all values inside a details element
     * @return string
     */
    protected function renderDataTable(): string
    {
        $out = '<details class="ff-chart-data"><summary>' . self::escape($this->_('Show data')) . '</summary>';
        $out .= '<table>';
        if ($this->title !== '') {
            $out .= '<caption>' . self::escape($this->title) . '</caption>';
        }
        $out .= '<thead><tr><td></td>';
        foreach ($this->datasets as $dataset) {
            $out .= '<th scope="col">' . self::escape((string)$dataset['label']) . '</th>';
        }
        $out .= '</tr></thead><tbody>';
        // one row per label - or per value, if there are more values than labels
        $rows = count($this->labels);
        foreach ($this->datasets as $dataset) {
            $rows = max($rows, count($dataset['data']));
        }
        for ($i = 0; $i < $rows; $i++) {
            $out .= '<tr><th scope="row">' . self::escape($this->labels[$i] ?? '') . '</th>';
            foreach ($this->datasets as $dataset) {
                $value = $dataset['data'][$i] ?? '';
                $out .= '<td>' . self::escape(is_scalar($value) ? (string)$value : json_encode($value)) . '</td>';
            }
            $out .= '</tr>';
        }
        $out .= '</tbody></table></details>';
        return $out;
    }

    /**
     * Add Chart.js and the initialization script to $config->scripts - only once per request
     * Is called by render(); call it directly if the first chart of a page is loaded via Ajax
     * @return void
     */
    public static function loadAssets(): void
    {
        if (self::$assetsLoaded) {
            return;
        }
        $config = \ProcessWire\wire('config');
        $base = dirname(__DIR__);
        $url = $config->urls->get('FrontendForms');
        foreach (['chart.umd.min.js', 'frontendforms-charts.js'] as $file) {
            $path = $base . '/assets/js/' . $file;
            $version = is_file($path) ? (string)filemtime($path) : '';
            $config->scripts->add($url . 'assets/js/' . $file . ($version !== '' ? '?v=' . $version : ''));
        }
        self::$assetsLoaded = true;
    }

    /**
     * Escape a value for HTML text and attributes
     * @param string $value
     * @return string
     */
    protected static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

}
