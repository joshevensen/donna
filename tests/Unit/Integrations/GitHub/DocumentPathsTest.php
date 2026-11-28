<?php

use App\Integrations\GitHub\DocumentPaths;

// Story: every README and every markdown file in a doc or docs folder; never a dependency folder, never code.
it('decides from the path which files are docs', function (string $path, bool $wanted, bool $marketplace = false) {
    expect(DocumentPaths::wanted($path, $marketplace))->toBe($wanted);
})->with([
    'the README' => ['README.md', true],
    'a README with no extension' => ['README', true],
    'a README of another kind, deep down' => ['packages/billing/readme.txt', true],
    'markdown under docs' => ['docs/vision.md', true],
    'markdown deep under docs' => ['docs/tech/phase-4.md', true],
    'markdown under a doc folder that is not at the top' => ['packages/api/doc/auth.md', true],
    'Orc\'s rules' => ['.orc/decisions/resolved.md', true],
    'markdown outside any docs folder' => ['CHANGELOG.md', false],
    'a file that only looks like a README' => ['README-old.md', false],
    'something in docs that is not markdown' => ['docs/diagram.png', false],
    'code' => ['app/Models/User.php', false],
    'a mockup, which is not markdown' => ['docs/tech/phase-4/mockup/Main.dc.html', false],
    'a README in vendor' => ['vendor/laravel/framework/README.md', false],
    'docs in node_modules' => ['node_modules/react/docs/api.md', false],
    'a README in a build folder' => ['public/build/README.md', false],
    'docs in a nested dependency folder' => ['tools/bower_components/x/docs/a.md', false],
    'a dist folder' => ['dist/docs/a.md', false],
    // How Donna knows Orc: a rule about the kind of repo, not about hexbyte by name.
    'a plugin skill in a marketplace repo' => ['plugins/orc/skills/ship/SKILL.md', true, true],
    'a plugin template in a marketplace repo' => ['plugins/orc/templates/decisions.md', true, true],
    'the same path in an ordinary repo' => ['plugins/orc/skills/ship/SKILL.md', false, false],
    'a plugin script in a marketplace repo' => ['plugins/orc/scripts/gh-rest', false, true],
]);

it('knows a plugin marketplace by its manifest', function () {
    expect(DocumentPaths::isMarketplace(['README.md', '.claude-plugin/marketplace.json']))->toBeTrue()
        ->and(DocumentPaths::isMarketplace(['README.md', 'plugins/orc/.claude-plugin/plugin.json']))->toBeFalse();
});
