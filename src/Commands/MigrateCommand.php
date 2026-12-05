<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Commands;

use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'migrate',
    description: 'Migrate laradumps.yaml to the latest v2 format and lens.observers layout (keeps a .bak backup)',
    hidden: false
)]
class MigrateCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('');

        if (!Config::exists()) {
            $output->writeln('  ❌  <error>laradumps.yaml not found. Run `vendor/bin/laradumps init` first.</error>');
            $output->writeln('');

            return Command::FAILURE;
        }

        $changes = Config::pendingMigrations();

        if (!Config::migrateFile()) {
            $output->writeln('  ✅  <info>laradumps.yaml is already up to date (v2).</info>');
            $output->writeln('');

            return Command::SUCCESS;
        }

        $output->writeln('  ✅  <info>laradumps.yaml migrated.</info> Backup saved at <comment>' . Config::backupPath() . '</comment>');

        foreach ($changes as $change) {
            $output->writeln('      • ' . $change);
        }

        $output->writeln('');

        return Command::SUCCESS;
    }
}
