<?php

/**
 * Prepares the freshly imported ProcessWire site for the FrontendForms test suite:
 * - installs FrontendForms
 * - installs LanguageSupport and adds a second language (LanguageTest)
 * - creates a "basic-page" page with the title "About" (TextLogicTest, rule uniqueStringValueOfPWField)
 *
 * Usage: php setup-site.php <processwire-dir> modules|content
 *   modules: install FrontendForms and LanguageSupport
 *   content: add the second language and the "About" page - must run in a new
 *            process, because $languages is only available after LanguageSupport
 *            was loaded during the boot of ProcessWire
 */

namespace ProcessWire;

$pwDir = $argv[1] ?? '';
$step = $argv[2] ?? '';
if ($pwDir === '' || !is_file($pwDir . '/index.php') || !in_array($step, ['modules', 'content'], true)) {
    fwrite(STDERR, "Usage: php setup-site.php <processwire-dir> modules|content\n");
    exit(1);
}

chdir($pwDir);
include $pwDir . '/index.php';
/** @var ProcessWire $wire */

$modules = $wire->modules;
$modules->refresh();

// run as superuser, installing modules and adding languages needs it
$wire->users->setCurrentUser($wire->users->get($wire->config->superUserPageID));

if ($step === 'modules') {
    // FrontendForms
    if (!$modules->isInstalled('FrontendForms')) {
        $modules->install('FrontendForms');
    }
    echo "FrontendForms installed\n";

    // LanguageSupport (the second language is added in the "content" step)
    if (!$modules->isInstalled('LanguageSupport')) {
        $modules->install('LanguageSupport');
    }
    echo "LanguageSupport installed\n";
    exit(0);
}

// --- content ---
$languages = $wire->languages;
if (!$languages) {
    fwrite(STDERR, "LanguageSupport is not installed - run the modules step first\n");
    exit(1);
}
if (!$languages->get('name=de')->id) {
    $de = $languages->add('de');
    $de->title = 'Deutsch';
    $de->save();
}
echo 'Languages: ' . $languages->find('')->implode(', ', 'name') . "\n";

// page "About" (template basic-page) below the homepage
$home = $wire->pages->get('/');
if (!$wire->pages->get('template=basic-page, title=About, include=all')->id) {
    $about = new Page();
    $about->template = 'basic-page';
    $about->parent = $home;
    $about->name = 'about';
    $about->title = 'About';
    $about->save();
}
echo "Page \"About\" created\n";
