<?php

use App\Http\Controllers\Pedidos\DescargaDeArchivosController;
use App\Livewire\Taller\Pedidos;
use App\Livewire\Taller\Pedidos\Crear;
use App\Livewire\Taller\Pedidos\Detalle;
use App\Models\Ventas\Pedido;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pedidos
|--------------------------------------------------------------------------
| Se carga dentro del grupo del workspace (auth → tipo:taller → taller.actual).
| Entrar pide ver todos los pedidos o los asignados (PedidoPolicy::viewAny);
| crear pide `pedidos.gestionar`. Cada acción de los componentes vuelve a
| comprobar su permiso. La pestaña Entregas la monta la página de Pedidos.
*/

Route::get('/pedidos/crear', Crear::class)
    ->middleware('can:pedidos.gestionar')
    ->name('pedidos.crear');

// Los archivos de un pedido solo salen por acá: el disco es privado.
Route::get('/pedidos/{pedido}/arte/{archivo}', [DescargaDeArchivosController::class, 'arte'])
    ->whereUuid(['pedido', 'archivo'])
    ->middleware('can:viewAny,'.Pedido::class)
    ->name('pedidos.arte');

Route::get('/pedidos/{pedido}/mockup/{version}', [DescargaDeArchivosController::class, 'mockup'])
    ->whereUuid('pedido')
    ->whereNumber('version')
    ->middleware('can:viewAny,'.Pedido::class)
    ->name('pedidos.mockup');

Route::get('/pedidos/{pedido}', Detalle::class)
    ->whereUuid('pedido')
    ->middleware('can:viewAny,'.Pedido::class)
    ->name('pedidos.detalle');

Route::get('/pedidos/{vista?}', Pedidos::class)
    ->whereIn('vista', Pedidos::VISTAS)
    ->middleware('can:viewAny,'.Pedido::class)
    ->name('pedidos');
