<?php

function checkAudit(string $case, bool $ok): void
{
    global $checks, $failures;
    $checks++;
    $failures += (int) !$ok;
    echo ($ok ? 'PASS ' : 'FAIL ') . "$case\n";
}
