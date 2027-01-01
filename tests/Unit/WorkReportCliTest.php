<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

#[CoversNothing]
final class WorkReportCliTest extends TestCase
{
    public function testReportUsesSelectedConfigAndFallsBackToDefault(): void
    {
        $filesystem = new Filesystem();
        $homeDir = sys_get_temp_dir() . '/wr-' . bin2hex(random_bytes(6));
        $configPath = $homeDir . '/alternate.yaml';
        $defaultPath = $homeDir . '/.config/work-reporter/config.yaml';
        $emptyMessage = 'No time entries found in the source: "plainJson"';

        try {
            $filesystem->dumpFile($homeDir . '/entries.json', '{"timeEntries":[]}');
            $filesystem->dumpFile($configPath, <<<YAML
                source: plainJson
                destination: youTrack
                sources:
                    plainJson:
                        filePath: $homeDir/entries.json
                destinations:
                    youTrack:
                        url: https://example.test
                        token: test
                YAML);

            foreach (['--config', '-c'] as $option) {
                $process = $this->runReport($homeDir, 'work:report', $option, $configPath);
                self::assertSame(0, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());
                self::assertStringContainsString($emptyMessage, $process->getOutput());
            }

            $process = $this->runReport($homeDir, 'work:report');
            self::assertSame(1, $process->getExitCode());
            self::assertStringContainsString($defaultPath, $process->getOutput());

            $filesystem->copy($configPath, $defaultPath);
            $process = $this->runReport($homeDir);
            self::assertSame(0, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());
            self::assertStringContainsString($emptyMessage, $process->getOutput());
        } finally {
            $filesystem->remove($homeDir);
        }
    }

    private function runReport(string $homeDir, string ...$arguments): Process
    {
        $process = new Process(
            [PHP_BINARY, 'bin/console', ...$arguments],
            dirname(__DIR__, 2),
            ['HOME' => $homeDir, 'USERPROFILE' => $homeDir, 'COLUMNS' => '200'],
        );
        $process->run();

        return $process;
    }
}
