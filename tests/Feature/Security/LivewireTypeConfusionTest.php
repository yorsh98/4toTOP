<?php

use App\Livewire\Ausentismo;
use App\Livewire\BitacoraPruebasPage;
use App\Livewire\BuscadorSentenciasTabla;
use App\Livewire\DocumentosBackofficePage;
use App\Livewire\InsumosGestionPage;
use App\Livewire\InsumosInventarioPage;
use App\Livewire\InsumosSolicitudesPage;
use App\Livewire\LibertadTabla;
use App\Livewire\OficioTabla;
use App\Livewire\Security\RolePermissionsPage;
use App\Livewire\VisitaCarcelPage;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

/**
 * H11: un valor de tipo incompatible en una propiedad tipada escribible no debe producir 500.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $user = User::factory()->create();
    $user->assignRole('SuperAdmin');
    $this->actingAs($user);
});

/**
 * Todas las propiedades públicas int/float/bool/array sin #[Locked] de app/Livewire.
 *
 * @return array<string, array{class-string, string, string}>
 */
function h11WritableProperties(): array
{
    $root = dirname(__DIR__, 3).'/app/Livewire';
    $found = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $class = 'App\\Livewire\\'.str_replace('/', '\\', substr($file->getPathname(), strlen($root) + 1, -4));

        if (! class_exists($class) || ! is_subclass_of($class, Component::class) || (new ReflectionClass($class))->isAbstract()) {
            continue;
        }

        foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $type = $property->getType();

            if ($property->isStatic()
                || str_starts_with($property->class, 'Livewire\\')
                || ! $type instanceof ReflectionNamedType
                || ! in_array($type->getName(), ['int', 'float', 'bool', 'array'], true)
                || $property->getAttributes(Locked::class) !== []
                // La agrega el trait WithPagination, no es del componente.
                || $property->getName() === 'paginators') {
                continue;
            }

            $found[class_basename($class).'::'.$property->getName()] = [$class, $property->getName(), $type->getName()];
        }
    }

    ksort($found);

    return $found;
}

/**
 * Valores que PHP no puede asignar al tipo. En bool los escalares se convierten sin error.
 */
function h11InvalidValues(string $type): array
{
    return match ($type) {
        'int', 'float' => ["10'", 'abc', [1], ['a' => 'b']],
        'bool' => [[1], ['a' => 'b']],
        'array' => ['abc', 5, true],
    };
}

function h11Test(string $class)
{
    $params = $class === RolePermissionsPage::class
        ? ['role' => Role::findByName('SuperAdmin')]
        : [];

    return Livewire::test($class, $params);
}

it('finds the known writable properties', function () {
    expect(h11WritableProperties())->toHaveKeys([
        'OficioTabla::perPage', 'LibertadTabla::perPage', 'BuscadorSentenciasTabla::perPage', 'Ausentismo::perPage',
    ]);
});

it('survives invalid values on every writable typed property', function () {
    $failures = [];

    foreach (h11WritableProperties() as $name => [$class, $property, $type]) {
        $default = (new ReflectionClass($class))->getProperty($property)->getDefaultValue();

        foreach (h11InvalidValues($type) as $value) {
            try {
                $component = h11Test($class);
                $before = $component->get($property);
                $component->set($property, $value)->assertOk();
                $after = $component->get($property);

                if ($after !== $before && $after !== $default) {
                    $failures[] = "{$name} <- ".json_encode($value).' quedo en '.json_encode($after);
                }

                // El componente sigue respondiendo en la siguiente petición.
                $component->call('$refresh')->assertOk();
            } catch (Throwable $e) {
                $failures[] = "{$name} <- ".json_encode($value).': '.class_basename($e);
            }
        }
    }

    expect($failures)->toBe([], implode("\n", $failures));
});

it('does not fail on the known perPage cases', function (string $class, mixed $value) {
    Livewire::test($class)
        ->set('perPage', 25)
        ->set('perPage', $value)
        ->assertOk()
        ->assertSet('perPage', fn ($perPage) => in_array($perPage, [10, 25], true));
})->with([
    OficioTabla::class,
    LibertadTabla::class,
    BuscadorSentenciasTabla::class,
    Ausentismo::class,
])->with([
    'comilla' => "10'",
    'texto' => 'abc',
    'arreglo' => [[1]],
    'objeto' => [['a' => 'b']],
    'vacio' => '',
    'null' => null,
]);

it('does not fail on the typed property of the login form', function () {
    Volt::test('pages.auth.login')
        ->set('form.remember', [1])
        ->assertOk()
        ->assertSet('form.remember', false);
});

it('answers a real /livewire/update request normally', function (bool $debug) {
    // Con debug apagado Livewire convierte el TypeError en 419; con debug encendido es un 500.
    config(['app.debug' => $debug]);
    $snapshot = Livewire::test(OficioTabla::class)->snapshot;

    $response = $this->withExceptionHandling()->postJson('/livewire/update', ['components' => [[
        'snapshot' => json_encode($snapshot),
        'updates' => ['perPage' => "10'"],
        'calls' => [],
    ]]], ['X-Livewire' => 'true']);

    $response->assertOk();

    expect(json_decode($response->json('components.0.snapshot'), true)['data']['perPage'])->toBe(10);
})->with(['debug' => true, 'produccion' => false]);

it('keeps accepting valid values', function (string $class) {
    Livewire::test($class)
        ->set('perPage', '25')->assertSet('perPage', 25)
        ->set('perPage', 50)->assertSet('perPage', 50)
        ->assertOk();
})->with([
    OficioTabla::class,
    LibertadTabla::class,
    BuscadorSentenciasTabla::class,
    Ausentismo::class,
]);

it('keeps turning an emptied numeric input into null', function (string $class, string $property) {
    h11Test($class)->set($property, '')->assertOk()->assertSet($property, null);
})->with([
    [InsumosInventarioPage::class, 'stock_minimo'],
    [InsumosInventarioPage::class, 'reposicionCantidad'],
    [InsumosGestionPage::class, 'directCantidad'],
    [BitacoraPruebasPage::class, 'numeroDia'],
    [DocumentosBackofficePage::class, 'documentoOrden'],
]);

it('keeps accepting valid bool, array and nullable values', function () {
    Livewire::test(VisitaCarcelPage::class)
        ->set('nuevoPenalEnSantiago', true)->assertSet('nuevoPenalEnSantiago', true)
        ->set('causasPendientesSeleccionadas', ['1', '2'])->assertSet('causasPendientesSeleccionadas', ['1', '2'])
        ->assertOk();

    Livewire::test(InsumosSolicitudesPage::class)
        ->set('cart.7', 3)->assertSet('cart.7', 3);

    Livewire::test(InsumosGestionPage::class)
        ->set('directInsumoId', '4')->assertSet('directInsumoId', 4)
        ->set('directInsumoId', '')->assertSet('directInsumoId', null);

    Volt::test('pages.auth.login')->set('form.remember', true)->assertSet('form.remember', true);
});

it('still rejects properties that do not exist', function () {
    Livewire::test(OficioTabla::class)->set('noExiste', 'x');
})->throws(PublicPropertyNotFoundException::class);
