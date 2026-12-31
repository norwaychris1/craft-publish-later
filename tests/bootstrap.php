<?php
// Finds Composer's autoloader: PUBLISHLATER_AUTOLOAD, then this plugin's own vendor, then a Craft project above it.
$candidates = array_filter([
    getenv('PUBLISHLATER_AUTOLOAD') ?: null,
    __DIR__ . '/../vendor/autoload.php',
    __DIR__ . '/../../../vendor/autoload.php',
]);
foreach ($candidates as $file) {
    if (is_file($file)) {
        require $file;
        require_once dirname($file) . '/yiisoft/yii2/Yii.php';
        spl_autoload_register(function ($class) {
            $prefix = 'urgesta\\publishlater\\';
            if (strpos($class, $prefix) === 0) {
                $path = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if (is_file($path)) {
                    require $path;
                }
            }
        });
        return;
    }
}
fwrite(STDERR, "No Composer autoloader found. Set PUBLISHLATER_AUTOLOAD to a vendor/autoload.php that has yiisoft/yii2 (a Craft 5 vendor folder).\n");
exit(1);
