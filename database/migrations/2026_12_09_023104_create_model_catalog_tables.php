<?php

use Dotenv\Dotenv;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The model catalog: the chat models Donna can use, what each costs, how it
 * scores per capability, and which one each capability uses now.
 *
 * Seeded with the prices `config/donna.php` held before this phase and the
 * three models its environment variables chose, so a deploy changes nothing.
 */
return new class extends Migration
{
    /**
     * USD per million tokens, as `donna.pricing.models` held them (November 2026).
     *
     * @var array<string, array{display_name: string, input: float, cache_write: float, cache_write_1h: float, cache_read: float, output: float, long_context?: array<string, float|int>}>
     */
    private const array PRICES = [
        'claude-opus-5-5' => ['display_name' => 'Claude Opus 5.5', 'input' => 4.00, 'cache_write' => 5.00, 'cache_write_1h' => 8.00, 'cache_read' => 0.20, 'output' => 20.00],
        'claude-sonnet-5-5' => ['display_name' => 'Claude Sonnet 5.5', 'input' => 2.00, 'cache_write' => 2.50, 'cache_write_1h' => 4.00, 'cache_read' => 0.10, 'output' => 10.00],
        'claude-sonnet-5' => ['display_name' => 'Claude Sonnet 5', 'input' => 2.00, 'cache_write' => 2.50, 'cache_write_1h' => 4.00, 'cache_read' => 0.20, 'output' => 10.00],
        'claude-haiku-5-5' => [
            'display_name' => 'Claude Haiku 5.5', 'input' => 0.10, 'cache_write' => 0.125, 'cache_write_1h' => 0.20, 'cache_read' => 0.01, 'output' => 0.50,
            'long_context' => ['threshold' => 100_000, 'input' => 0.50, 'cache_write' => 0.625, 'cache_write_1h' => 1.00, 'cache_read' => 0.05, 'output' => 2.50],
        ],
    ];

    /**
     * The three settings, from the variables that chose them before, with the defaults they had.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const array SETTINGS = [
        'reply' => ['DONNA_REPLY_MODEL', 'claude-sonnet-5-5'],
        'tagging' => ['DONNA_TAGGING_MODEL', 'claude-haiku-5-5'],
        'extraction' => ['DONNA_EXTRACTION_MODEL', 'claude-sonnet-5-5'],
    ];

    private const float MARGIN = 0.05;

    /** On the evals' 0 to 1 scale, where the judge's "acceptable with a flaw he would notice" (3 of 5) is 0.5. */
    private const float FLOOR = 0.5;

    public function up(): void
    {
        Schema::create('ai_models', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('model_id')->unique();
            $table->string('display_name')->nullable();
            $table->string('status');
            $table->timestamp('retires_at')->nullable();
            // The Models API's own capability flags, as it returned them.
            $table->jsonb('api_capabilities')->nullable();
            // USD per million tokens. Null until Josh enters a price.
            $table->decimal('input', 12, 6)->nullable();
            $table->decimal('cache_write', 12, 6)->nullable();
            $table->decimal('cache_write_1h', 12, 6)->nullable();
            $table->decimal('cache_read', 12, 6)->nullable();
            $table->decimal('output', 12, 6)->nullable();
            // The higher card for a request whose prompt passes `threshold` tokens, where one applies.
            $table->jsonb('long_context')->nullable();
            $table->timestamp('priced_at')->nullable();
            $table->timestamp('first_seen_at');
            // When Josh was told each kind of news, so he is told once.
            $table->timestamp('new_noted_at')->nullable();
            $table->timestamp('leaving_noted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_model_capabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_model_id')->constrained()->cascadeOnDelete();
            $table->string('capability');
            $table->string('fit');
            // What the proposal call said when the model appeared: worth trying here or not, and why.
            $table->boolean('recommended')->nullable();
            $table->text('reason')->nullable();
            // The latest score, copied from a finished eval run.
            $table->decimal('score', 5, 4)->nullable();
            $table->decimal('cost_per_case_usd', 12, 6)->nullable();
            $table->foreignId('eval_run_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('scored_at')->nullable();
            $table->timestamps();

            $table->unique(['ai_model_id', 'capability']);
        });

        Schema::create('capability_settings', function (Blueprint $table) {
            $table->id();
            $table->string('capability')->unique();
            $table->foreignId('ai_model_id')->constrained()->restrictOnDelete();
            $table->decimal('margin', 5, 4);
            $table->decimal('floor', 5, 4);
            $table->timestamps();
        });

        $this->seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('capability_settings');
        Schema::dropIfExists('ai_model_capabilities');
        Schema::dropIfExists('ai_models');
    }

    private function seed(): void
    {
        $now = now();
        $settings = array_map(fn (array $setting): string => $this->configured(...$setting), self::SETTINGS);

        // Every priced model, and any model the server's variables named that wasn't priced.
        $models = array_unique([...array_keys(self::PRICES), ...array_values($settings)]);

        foreach ($models as $modelId) {
            $price = self::PRICES[$modelId] ?? null;

            $id = DB::table('ai_models')->insertGetId([
                'provider' => 'anthropic',
                'model_id' => $modelId,
                'display_name' => $price['display_name'] ?? null,
                'status' => 'active',
                'input' => $price['input'] ?? null,
                'cache_write' => $price['cache_write'] ?? null,
                'cache_write_1h' => $price['cache_write_1h'] ?? null,
                'cache_read' => $price['cache_read'] ?? null,
                'output' => $price['output'] ?? null,
                'long_context' => isset($price['long_context']) ? json_encode($price['long_context']) : null,
                'priced_at' => $price === null ? null : $now,
                'first_seen_at' => $now,
                // Already known to Josh: there is no news to tell him about these.
                'new_noted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Each could already be compared on any kind of work before the catalog, so each still can.
            foreach (array_keys(self::SETTINGS) as $capability) {
                DB::table('ai_model_capabilities')->insert([
                    'ai_model_id' => $id,
                    'capability' => $capability,
                    'fit' => 'approved',
                    'reason' => 'In use or priced before the catalog existed.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        foreach ($settings as $capability => $modelId) {
            DB::table('capability_settings')->insert([
                'capability' => $capability,
                'ai_model_id' => DB::table('ai_models')->where('model_id', $modelId)->value('id'),
                'margin' => self::MARGIN,
                'floor' => self::FLOOR,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * What the server's variable chose. Forge caches the config before it
     * migrates, and `env()` reads nothing once it is cached, so the `.env`
     * file itself is read too.
     */
    private function configured(string $name, string $default): string
    {
        $value = env($name);

        if (blank($value) && is_file(base_path('.env'))) {
            $value = Dotenv::parse((string) file_get_contents(base_path('.env')))[$name] ?? null;
        }

        return filled($value) ? (string) $value : $default;
    }
};
