# History reconstruction note

This Git history is a reconstruction from release/package snapshots, not a recovered original `.git` directory.

The R23.9 preview1 package is the first available complete source snapshot, so it is intentionally represented as a single baseline import. Earlier R23.8 documents remain in the tree as project records, but their exact code changes are not split into fabricated commits.

From R23.9 preview1 onward, package differences were split into thematic commits while preserving the exact release trees at the annotated release tags. This makes the history useful for review, `git bisect`, cherry-picking and `git format-patch` without pretending to know unavailable pre-snapshot chronology.
