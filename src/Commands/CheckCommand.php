<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Commands;

use Exception;
use LaraDumps\LaraDumpsCore\Actions\GitDirtyFiles;
use LaraDumps\LaraDumpsCore\Support\CheckCodeSnippet;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;

use function Termwind\{render, renderUsing};

#[AsCommand(
    name: 'check',
    description: 'Check if you forgot any ds() in your files',
    hidden: false
)]
class CheckCommand extends Command
{
    private string $defaultTextToSearch = 'ds[qd12345]?';

    private string $defaultTextToIgnore = '@dsAutoClearOnPageReload';

    protected function configure(): void
    {
        $this
            ->addOption('dirty', null, InputOption::VALUE_OPTIONAL, 'Search only files that are dirty in git', false)
            ->addOption('dir', null, InputOption::VALUE_REQUIRED, 'Directories that will be filtered separated by comma')
            ->addOption('ignore', null, InputOption::VALUE_REQUIRED, 'Directories to be ignored separated by comma')
            ->addOption('text', null, InputOption::VALUE_REQUIRED, 'Texts that will be searched separated by a comma')
            ->addOption('extension', null, InputOption::VALUE_REQUIRED, 'File extensions that will be searched separated by a comma')
            ->addOption('ignore-files', null, InputOption::VALUE_REQUIRED, 'Files that will be ignored separated by a comma')
            ->addArgument('stop-on-failure', InputArgument::OPTIONAL, 'Stop the search if a match is found')
            ->addOption('exactly', null, InputOption::VALUE_OPTIONAL, 'Search only for the words in --text', false);
    }

    /**
     * @throws Exception
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $startTime = microtime(true);

        if (function_exists('Termwind\renderUsing')) {
            renderUsing($output);
        }

        $output->writeln('');
        $dirOption = $this->stringOption($input, 'dir');

        if ($this->prepareCsvPaths($input, 'dir') === []) {
            $output->writeln(' 👋️ <error>Whoops. Specify the folders you need to search in --dir option in the comma separated</error>');
            $output->writeln('');

            return Command::FAILURE;
        }

        if ($this->flag($input, 'exactly')) {
            if ($this->stringOption($input, 'text') === '') {
                $output->writeln(' 👋️ <error>Whoops. Specify the --text option when using the --exactly option</error>');
                $output->writeln('');

                return Command::FAILURE;
            }

            $this->defaultTextToSearch = '';
        }

        $output->writeln(' 🔍 <info>LaraDumps is searching for words used in debugging in: ' . $dirOption . '</info>');

        return $this->runScan($input, $output, $startTime);
    }

    private function runScan(InputInterface $input, OutputInterface $output, float $startTime): int
    {
        $extOption  = $this->stringOption($input, 'extension');
        $extensions = $extOption !== '' ? array_map(trim(...), explode(',', $extOption)) : ['php'];
        $dirtyFiles = [];

        if ($this->flag($input, 'dirty')) {
            $dirtyFiles = GitDirtyFiles::run($extensions);

            if ($dirtyFiles === null) {
                $output->writeln(' 👋️ <error>Whoops. Git could not list the changed files. --dirty needs a git repository</error>');
                $output->writeln('');

                return Command::FAILURE;
            }

            if ($dirtyFiles === []) {
                $this->displaySuccess($output, '0');

                return Command::SUCCESS;
            }
        }

        $files          = CheckFileScanner::findFiles($this->prepareCsvPaths($input, 'dir'), $extensions, $this->prepareCsvPaths($input, 'ignore'));
        $totalCount     = $dirtyFiles !== [] ? count($dirtyFiles) : count($files);
        $progressBar    = new ProgressBar($output, $totalCount);
        $filesToIgnore  = $this->prepareCsvPaths($input, 'ignore-files');
        $textToIgnore   = [$this->defaultTextToIgnore];
        $searchPatterns = $this->prepareTextToSearch($input);
        $stopOnFailure  = boolval($input->getArgument('stop-on-failure'));

        $output->writeln('');
        $matches = $this->collectMatches($files, $dirtyFiles, $filesToIgnore, $textToIgnore, $searchPatterns, $stopOnFailure, $progressBar);

        return $this->renderResult($output, $matches, $progressBar, $startTime);
    }

    /**
     * @param  list<\SplFileInfo>  $files
     * @param  list<string>  $dirtyFiles
     * @param  list<string>  $filesToIgnore
     * @param  list<string>  $textToIgnore
     * @param  list<string>  $searchPatterns
     * @return list<CheckCodeSnippet>
     */
    private function collectMatches(
        array $files,
        array $dirtyFiles,
        array $filesToIgnore,
        array $textToIgnore,
        array $searchPatterns,
        bool $stopOnFailure,
        ProgressBar $progressBar,
    ): array {
        $matches = [];

        foreach ($files as $file) {
            $found   = CheckFileScanner::scanFile($file, $dirtyFiles, $filesToIgnore, $textToIgnore, $searchPatterns, $stopOnFailure, $progressBar->advance(...));
            $matches = [...$matches, ...$found];

            if ($stopOnFailure && $matches !== []) {
                break;
            }
        }

        return $matches;
    }

    /** @param list<CheckCodeSnippet> $matches */
    private function renderResult(OutputInterface $output, array $matches, ProgressBar $progressBar, float $startTime): int
    {
        $output->writeln('');

        foreach ($matches as $iterator => $content) {
            $this->displayCodeBlock($output, $iterator, $content);
        }

        $progressBar->finish();
        $duration = $this->getDuration($startTime);
        $total    = count($matches);

        if ($total > 0) {
            $this->displayErrorFound($output, $total, $matches, $duration);

            return Command::FAILURE;
        }

        $this->displaySuccess($output, $duration);

        return Command::SUCCESS;
    }

    private function flag(InputInterface $input, string $name): bool
    {
        $value = $input->getOption($name);

        return $value === null || boolval($value);
    }

    private function stringOption(InputInterface $input, string $name): string
    {
        $val = $input->getOption($name);

        return is_string($val) ? $val : '';
    }

    private function getDuration(float $startTime): string
    {
        $duration = (microtime(true) - $startTime) * 1000;

        if ($duration > 60000) {
            $mins = floor($duration / 60000);
            $secs = round(fmod($duration, 60000) / 1000, 2);

            return $mins . ' mins, ' . $secs . ' secs';
        }

        if ($duration > 1000) {
            return round($duration / 1000, 2) . ' secs';
        }

        return round($duration) . 'ms';
    }

    /** @return list<string> */
    private function prepareCsvPaths(InputInterface $input, string $option): array
    {
        $array = [];

        foreach (explode(',', $this->stringOption($input, $option)) as $dir) {
            $trimmed = trim($dir);

            if ($trimmed !== '') {
                $array[] = appBasePath() . $trimmed;
            }
        }

        return $array;
    }

    /** @return list<string> */
    private function prepareTextToSearch(InputInterface $input): array
    {
        $textToSearch = [];
        $values       = explode(',', $this->stringOption($input, 'text'));
        $mergedValues = array_unique(array_merge(explode(',', $this->defaultTextToSearch), $values));

        foreach ($mergedValues as $search) {
            $search = trim($search);

            if ($search !== '') {
                $textToSearch[] = '(^|\W)' . $search . '\(';
            }
        }

        return $textToSearch;
    }

    private function displayCodeBlock(OutputInterface $output, int $iterator, CheckCodeSnippet $snippet): void
    {
        $output->writeln('');
        $output->writeln(' ' . ($iterator + 1) . ' <href=' . $snippet->realPath . '>' . $snippet->realPath . ':' . $snippet->line . '</>');

        if (function_exists('Termwind\render')) {
            render(<<<HTML
            <div class="space-x-1 mx-2 mb-1">
                <code line="{$snippet->line}" start-line="{$snippet->startLine}">
                {$snippet->contents}
                </code>
            </div>
            HTML);

            return;
        }

        $output->writeln($snippet->contents);
    }

    private function displaySuccess(OutputInterface $output, string $duration): void
    {
        if (function_exists('Termwind\render')) {
            render(
                <<<HTML
<div>
    <div class="flex">
        <span class="flex-1 content-repeat-[-] text-gray"></span>
    </div>
    <div>
        <div class="text-green ml-2">
          ✅  <span class="mx-1"><span class="font-bold">SUCCESS</span> - No results found</span>
        </div>
        <div class=" ml-2 mt-0.5">
           🕗 Duration: $duration
        </div>
    </div>
    <div></div>
</div>
HTML
            );

            return;
        }

        $output->writeln('  ✅  <info> SUCCESS </info> - No results found');
        $output->writeln("  🕗 Duration: $duration");
    }

    /** @param list<CheckCodeSnippet> $matches */
    private function displayErrorFound(OutputInterface $output, int $total, array $matches, string $duration): void
    {
        $totalFiles        = count(array_unique(array_column($matches, 'realPath')));
        $totalErrorMessage = $total === 1 ? 'error' : 'errors';
        $totalFileMessage  = $totalFiles === 1 ? 'file' : 'files';
        $message           = 'Found ' . $total . ' ' . $totalErrorMessage . ' / ' . $totalFiles . ' ' . $totalFileMessage;

        if (function_exists('Termwind\render')) {
            render(
                <<<HTML
<div>
    <div class="flex">
        <span class="flex-1 content-repeat-[-] text-gray"></span>
    </div>
    <div>
        <div class="text-red ml-2">
          ❌  <span class="mx-1"><span class="font-bold">ERROR</span> - $message</span>
        </div>
        <div class=" ml-2 mt-0.5">
           🕗 Duration: $duration
        </div>
    </div>
    <div></div>
</div>
HTML
            );

            return;
        }

        $output->writeln("  ❌  <error> ERROR </error> - $message");
        $output->writeln("  🕗 Duration: $duration");
    }
}
