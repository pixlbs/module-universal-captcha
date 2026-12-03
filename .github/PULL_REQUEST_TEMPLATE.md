<!--
Thanks for opening a pull request. A short summary and the checklist below keep reviews fast.
-->

## Summary

<!-- What does this pull request do? Two or three bullets is plenty. -->

- 

## Motivation

<!-- Why is the change needed? Link the issue: Closes #123. -->

Closes #

## How to test

<!-- Steps in the admin or on the storefront, the provider used, or "run the tests" if purely internal. -->

1. 

## Checklist

- [ ] Branch is based on the latest `main`.
- [ ] Commits follow [Conventional Commits](https://www.conventionalcommits.org/) (`feat:`, `fix:`, `refactor:`, `test:`, `chore:`, `docs:`).
- [ ] `composer test` passes locally (PHPUnit, PHPStan, PHP-CS-Fixer, PHPCS).
- [ ] A change to what a form or the runtime does: the end-to-end suite in `Test/End-2-end` passes against a store
      with the package installed (see the README), with a test for it there.
- [ ] New PHP files start with `declare(strict_types=1);`.
- [ ] The README is updated if behavior or configuration changed.
