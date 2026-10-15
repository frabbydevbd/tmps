<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;

class MakeCrudCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'make:crud
                            {name : Model name, e.g. Admin/Role}
                            {--p= : Optional folder path (alias for --path)}
                            {--path= : Optional folder path}';
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate a complete CRUD setup (Model, Migration, Controller, Request, Resource) for the specified model name and path.';
    /**
     * Execute the console command.
     */
    public function handle()
    {
        [$class, $modelNamespace, $modelPath] = $this->parseModlePath($this->argument('name'));
        $folder = trim($this->option('p') ?? ($this->option('path') ?? ''), '/');

        $path = explode('/', $folder);
        $path = implode('\\', $path);

        $this->generateFile('model', $modelPath, $class, $modelNamespace, '');
        $this->generateFile('factory', trim("database/factories/{$folder}", '/') . "/{$class}Factory.php", $class, rtrim("\\{$path}", '\\'), $modelNamespace);
        $table = $this->createMigration($class);
        $this->generateFile('service', trim("app/Services/{$folder}", '/') . "/{$class}Service.php", $class, rtrim("\\{$path}", '\\'), $modelNamespace);
        $this->generateFile('request', trim("app/Http/Requests/{$folder}", '/') . "/{$class}Request.php", $class, rtrim("\\{$path}", '\\'), $modelNamespace);
        $this->generateFile('resource', trim("app/Http/Resources/{$folder}", '/') . "/{$class}Resource.php", $class, rtrim("\\{$path}", '\\'), $modelNamespace);
        $this->generateFile('controller', trim("app/Http/Controllers/v1/{$folder}", '/') . "/{$class}Controller.php", $class, rtrim("\\{$path}", '\\'), $modelNamespace);
        $this->appendApiRoute($class, rtrim("\\{$path}", '\\'));
        $this->generateFile('test', trim("tests/Feature/{$folder}", '/') . "/{$class}Test.php", $class, rtrim("\\{$path}", '\\'), $modelNamespace, $table);
    }

    protected function generateFile(
        string $type,
        string $path,
        string $class,
        string $namespace,
        string $modelNamespace,
        ?string $table = null,
    ): void {
        $stub = file_get_contents(base_path("stubs/crud/{$type}.stub"));
        $content = str_replace([
            '$CLASS$',
            '$NAMESPACE$',
            '$MODEL_NAMESPACE$',
            '$LOWER_CLASS$',
            '$TABLE$',
        ], [
            $class,
            $namespace,
            $modelNamespace,
            lcfirst($class),
            $table,
        ], $stub);

        $typeStudly = Str::studly($type);
        if (!file_exists(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        if (File::exists(base_path($path))) {
            $this->warn("⚠️ {$typeStudly} '{$class}' already exists: {$path}");
        } else {
            file_put_contents(base_path($path), $content);
            $this->info("✅ {$typeStudly} created: {$path}");
        }
    }

    protected function createMigration(string $class): string
    {
        $table = Str::snake(Str::pluralStudly($class));
        $migrationName = "create_{$table}_table";
        $timestamp = now()->format('Y_m_d_His');
        $file = 'database/migrations/' . "{$timestamp}_create_{$table}_table.php";

        if ($this->migrationExists($migrationName)) {
            $this->warn("⚠️ Table '{$table}' already exists: {$file}");
        } else {
            $stub = file_get_contents(base_path("stubs/crud/migration.stub"));
            $content = str_replace(['$TABLE$'], [$table], $stub);
            file_put_contents(base_path($file), $content);
            $this->info("✅ Migration created: {$file}");
        }

        return $table;
    }


    protected function migrationExists(string $migrationName): bool
    {
        $existingMigrations = File::files(database_path('migrations'));
        foreach ($existingMigrations as $file) {
            if (Str::contains($file->getFilename(), $migrationName)) {
                return true;
            }
        }
        return false;
    }

    protected function parseModlePath(string $input): array
    {
        $fullPath = str_replace('\\', '/', $input);
        $segments = explode('/', $fullPath);
        $class = array_pop($segments);

        $modelNamespace = 'App\\Models';
        if (!empty($segments)) {
            $modelNamespace .= '\\' . implode('\\', $segments);
        }

        $modelFolderPath = 'app/Models';
        if (!empty($segments)) {
            $modelFolderPath .= '/' . implode('/', $segments);
        }

        $modelPath = "{$modelFolderPath}/{$class}.php";

        return [
            $class,
            $modelNamespace,
            $modelPath
        ];
    }

    protected function appendApiRoute(string $class, string $namespace): void
    {
        $apiFile = base_path('routes/api.php');
        $routeName = Str::kebab(lcfirst($class));
        $routeNamePlural = Str::kebab(Str::pluralStudly($class));

        $controller = "{$namespace}\\{$class}Controller";

        $routeEntry = "Route::apiResource('{$routeName}', App\\Http\\Controllers\\v1{$controller}::class);";
        $routeEntryActive = "Route::get('active/{$routeNamePlural}', [App\\Http\\Controllers\\v1{$controller}::class, 'getActive{$class}'])->name('{$routeName}.active');";

        $content = file_get_contents($apiFile);

        if (Str::contains($content, $routeEntry)) {
            $this->warn("⚠️ Route for '{$class}' already exists in api.php");
            return;
        }

        file_put_contents(
            $apiFile,
            PHP_EOL . $routeEntry . PHP_EOL,
            FILE_APPEND
        );

        $this->info("✅ API route added for '{$class}': /api/{$routeName}");

        if (Str::contains($content, $routeEntryActive)) {
            $this->warn("⚠️ Active route for '{$class}' already exists in api.php");
            return;
        }

        file_put_contents(
            $apiFile,
            $routeEntryActive . PHP_EOL,
            FILE_APPEND
        );

        $this->info("✅ Added Active route: /api/active/{$routeNamePlural}");
    }
}
