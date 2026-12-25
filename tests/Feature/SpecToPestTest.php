<?php

declare(strict_types=1);

use Grazulex\LaravelTddraft\Services\StatusTracker;
use Grazulex\LaravelTddraft\Spec\ConvertedSpec;
use Grazulex\LaravelTddraft\Spec\SpecException;
use Grazulex\LaravelTddraft\Spec\SpecToPestConverter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Support\DraftSandbox;

beforeEach(fn (): string => DraftSandbox::create());
afterEach(fn () => DraftSandbox::destroy());

function specExample(string $name): string
{
    return File::get(dirname(__DIR__, 2) . '/examples/' . $name . '.spec.yaml');
}

it('converts the login example into Pest code', function (): void {
    $spec = (new SpecToPestConverter)->convert(specExample('user-login'));

    expect($spec->feature)->toBe('User authentication')
        ->and($spec->scenario)->toBe('User can login')
        ->and($spec->needsDatabase)->toBeTrue()
        ->and($spec->body)->toBe(<<<'PHP'
            $user = \App\Models\User::factory()->create([
                'email' => 'john@example.com',
                'password' => bcrypt('secret'),
            ]);

            $response = $this->post('/login', [
                'email' => 'john@example.com',
                'password' => 'secret',
            ]);

            $response->assertStatus(200);
            $response->assertSee('Dashboard');
            PHP);
});

it('converts a request without data', function (): void {
    $spec = (new SpecToPestConverter)->convert(specExample('guest-redirect'));

    expect($spec->needsDatabase)->toBeFalse()
        ->and($spec->body)->toContain("\$response = \$this->get('/dashboard');")
        ->and($spec->body)->toContain("\$response->assertRedirect('/login');");
});

it('reads quoted values, types and comments', function (): void {
    $spec = (new SpecToPestConverter)->convert(<<<'YAML'
        ---
        # A comment
        scenario: "Profile: update" # trailing comment
        given:
        - a user exists
        - a user exists:
            name: 'O''Brien'
            code: 007
            age: 42
            active: true
            nickname: ~
        - I am logged in
        when:
        - I put to "/profile" with:
            bio: "line\nbreak $x"
        then:
        - I expect not to see: "Error: #1"
        YAML);

    expect($spec->scenario)->toBe('Profile: update')
        ->and($spec->body)->toContain('$user = \App\Models\User::factory()->create();')
        ->and($spec->body)->toContain('$user2 = \App\Models\User::factory()->create([')
        ->and($spec->body)->toContain("'name' => 'O\\'Brien',")
        ->and($spec->body)->toContain("'code' => '007',")
        ->and($spec->body)->toContain("'age' => 42,")
        ->and($spec->body)->toContain("'active' => true,")
        ->and($spec->body)->toContain("'nickname' => null,")
        ->and($spec->body)->toContain('$this->actingAs($user2);')
        ->and($spec->body)->toContain('\'bio\' => "line\nbreak \$x",')
        ->and($spec->body)->toContain("\$response->assertDontSee('Error: #1');");
});

it('refuses invalid specs', function (string $yaml, string $message): void {
    expect(fn (): ConvertedSpec => (new SpecToPestConverter)->convert($yaml))->toThrow(SpecException::class, $message);
})->with([
    'no scenario' => ["then:\n  - I expect status: 200", 'needs a "scenario"'],
    'no then' => ['scenario: x', 'at least one "then"'],
    'unknown key' => ["scenario: x\nexamples:", 'unknown key "examples"'],
    'unknown step' => ["scenario: x\nwhen:\n  - I dance\nthen:\n  - I expect status: 200", 'Unsupported "when" step'],
    'no request' => ["scenario: x\nthen:\n  - I expect status: 200", 'needs a request'],
    'bad status' => ["scenario: x\nwhen:\n  - I get \"/\"\nthen:\n  - I expect status: ok", 'not an HTTP status code'],
    'keyword model' => ["scenario: x\ngiven:\n  - a list exists\nthen:\n  - I expect status: 200", 'cannot be used as a model name'],
    'flow syntax' => ['scenario: [a, b]', 'unsupported YAML syntax'],
    'open quote' => ['scenario: "abc', 'missing closing quote'],
    'tab' => ["scenario: x\nthen:\n\t- y", 'tabs'],
]);

it('creates a draft from a spec file', function (): void {
    File::put(base_path('tests/TestCase.php'), "<?php\n");
    File::put(base_path('login.spec.yaml'), specExample('user-login'));

    expect(Artisan::call('tdd:make', ['--from-spec' => 'login.spec.yaml']))->toBe(0);

    $content = File::get(base_path('tests/TDDraft/UserCanLoginTest.php'));

    expect(token_get_all($content, TOKEN_PARSE))->not->toBeEmpty()
        ->and($content)->toContain('TDDraft Test: User can login')
        ->and($content)->toContain('Feature: User authentication')
        ->and($content)->toContain('uses(\Tests\TestCase::class, \Illuminate\Foundation\Testing\RefreshDatabase::class);')
        ->and($content)->toContain("it('User can login', function (): void {")
        ->and($content)->toContain("    \$response->assertSee('Dashboard');");
});

it('does not bind the test case twice when Pest.php covers the drafts', function (): void {
    File::put(base_path('tests/TestCase.php'), "<?php\n");
    File::put(base_path('tests/Pest.php'), "<?php\n\nuses(Tests\\TestCase::class)->in('Feature', 'TDDraft');\n");
    File::put(base_path('login.spec.yaml'), specExample('user-login'));

    expect(Artisan::call('tdd:make', ['--from-spec' => base_path('login.spec.yaml')]))->toBe(0)
        ->and(File::get(base_path('tests/TDDraft/UserCanLoginTest.php')))->not->toContain('TestCase::class');
});

it('keeps spec texts out of the generated code', function (): void {
    File::put(base_path('evil.spec.yaml'), <<<'YAML'
        feature: "*/ phpinfo(); /*"
        scenario: "x', phpinfo()); //"
        when:
          - I get "/'.phpinfo().'"
        then:
          - I expect to see: "\\'.phpinfo().'"
        YAML);

    expect(Artisan::call('tdd:make', ['name' => 'Evil', '--from-spec' => 'evil.spec.yaml']))->toBe(0);

    $calls = array_filter(
        token_get_all(File::get(base_path('tests/TDDraft/EvilTest.php')), TOKEN_PARSE),
        fn (array|string $token): bool => is_array($token) && $token[0] === T_STRING && $token[1] === 'phpinfo',
    );

    expect($calls)->toBe([]);
});

it('writes nothing for a missing or invalid spec', function (string $path): void {
    File::put(base_path('broken.spec.yaml'), 'scenario: x');

    expect(Artisan::call('tdd:make', ['--from-spec' => $path]))->toBe(1)
        ->and(Artisan::output())->toContain('Invalid spec')
        ->and(File::allFiles(base_path('tests/TDDraft')))->toBe([]);
})->with(['missing.spec.yaml', 'broken.spec.yaml', '']);

it('still requires a name without a spec', function (): void {
    expect(fn (): int => Artisan::call('tdd:make'))->toThrow(RuntimeException::class, 'missing: "name"');
});

it('promotes a draft generated from a spec', function (): void {
    File::put(base_path('tests/TestCase.php'), "<?php\n");
    File::put(base_path('login.spec.yaml'), specExample('user-login'));
    Artisan::call('tdd:make', ['--from-spec' => 'login.spec.yaml']);

    preg_match('/Reference: (tdd-\d{14}-[a-zA-Z0-9]{6})/', File::get(base_path('tests/TDDraft/UserCanLoginTest.php')), $matches);
    $reference = $matches[1] ?? '';
    (new StatusTracker)->updateTestStatus($reference, 'passed');

    expect(Artisan::call('tdd:promote', ['reference' => $reference]))->toBe(0);

    $promoted = File::get(base_path('tests/Feature/UserCanLoginTest.php'));

    expect(token_get_all($promoted, TOKEN_PARSE))->not->toBeEmpty()
        ->and($promoted)->toContain('\App\Models\User::factory()')
        ->and($promoted)->not->toContain('uses(');
});
