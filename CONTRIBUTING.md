# Contributing

Issues and pull requests are welcome in Russian or English.

- Run `php tests/run.php` and keep PHP 7.4 compatibility. There are no runtime dependencies, please keep it that way.
- A change in payment logic needs a test that fails without it.
- Never report `paid` without confirmation from the RosKassa API. An unknown state is an error, not "unpaid".
- Remove keys, order numbers and buyer data from logs before posting them.
- Report vulnerabilities as described in [SECURITY.md](SECURITY.md), not in public issues.
