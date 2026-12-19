<?php

namespace App\Traits;

trait Measurable
{
    /**
     * Measures execution time and memory usage of a given callable.
     *
     * Usage inside any class:
     *   $this->measure(fn() => $this->getBanks(), 'getBanks');
     *
     * @param callable $fn     The code to measure (wrap in a closure).
     * @param string   $label  A name for this measurement, used in the log/output.
     * @param bool     $echoOutput  If true, echoes results directly (useful for quick CLI/tinker checks).
     * @return mixed    The return value of $fn(), so measuring doesn't break the call chain.
     */
    private function measure(callable $fn, string $label = 'operation', bool $echoOutput = true): mixed
    {
        $startMemory = memory_get_usage();
        $startTime = microtime(true);

        $result = $fn();

        $endTime = microtime(true);
        $endMemory = memory_get_usage();

        $timeMs = ($endTime - $startTime) * 1000;
        $memoryKb = ($endMemory - $startMemory) / 1024;
        $peakKb = memory_get_peak_usage() / 1024;

        $summary = sprintf(
            "[%s] Time: %.3f ms | Memory: %.3f KB | Peak: %.3f KB",
            $label,
            $timeMs,
            $memoryKb,
            $peakKb
        );

        if ($echoOutput) {
            echo $summary . "\n";
        }

        // Also log it, in case this runs inside a web request where echo won't show
        logger()->info($summary);

        return $result;
    }
}
