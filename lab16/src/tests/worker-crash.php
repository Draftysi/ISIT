<?php
declare(strict_types=1);
// Only for the local Docker restart experiment. The container uses init: true.
$children = preg_split('/\s+/', trim((string) file_get_contents('/proc/1/task/1/children')), -1, PREG_SPLIT_NO_EMPTY);
foreach ($children as $child) {
    if (!ctype_digit($child)) continue;
    $args = @file_get_contents('/proc/'.$child.'/cmdline');
    if ($args === false || rtrim($args, "\0") !== "php\0bin/worker.php") continue;
    echo "Killing PHP worker PID $child (SIGKILL)\n";
    fflush(STDOUT);
    if (!posix_kill((int) $child, SIGKILL)) exit(2);
    exit(0);
}
fwrite(STDERR, "Worker child not found; no process was killed.\n");
exit(1);
