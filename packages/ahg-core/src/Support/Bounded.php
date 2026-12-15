<?php

/*
 * Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
 * Email: johan@plainsailingisystems.co.za
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Bounded (15 Dec 2026): every outside program a request starts runs under coreutils `timeout`, so one that hangs on
 * a bad file is stopped and cannot hold a PHP worker for good. It gets TERM at the limit and KILL two seconds later
 * if it ignores that. A stopped program exits 124 (137 after KILL), which callers already treat as a failure.
 * The limit reaches the program itself; GNU timeout also stops programs it starts, the Rust coreutils of Ubuntu 26.04
 * do not, so callers start the program directly rather than through a wrapper script.
 */

namespace AhgCore\Support;

final class Bounded
{
    /** The shell command, limited to $seconds. $cmd must already be escaped. */
    public static function command(string $cmd, int $seconds): string
    {
        return 'timeout -k 2 ' . max(1, $seconds) . ' ' . $cmd;
    }
}
