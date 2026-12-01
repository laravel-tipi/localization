# Contributing

Contributions are welcome through GitHub issues and pull requests.

## Development

The package requires PHP 8.5 or later.

Install dependencies:

```bash
composer install
```

Run the full check suite before submitting a pull request:

```bash
composer check
```

The suite runs on in-memory SQLite. To run it on MySQL 8.4 or PostgreSQL 15+, see "Testing and code style" in the README; database tests create the tables with migrations that `laravel-tipi/db-schema` generates, as an application does.

To apply code formatting:

```bash
composer format
```

Please keep changes focused, add or update tests for behavior changes, and avoid introducing public API changes without documenting them.
