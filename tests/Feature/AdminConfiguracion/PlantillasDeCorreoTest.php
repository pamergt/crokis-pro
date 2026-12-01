<?php

namespace Tests\Feature\AdminConfiguracion;

use App\Enums\ClaveRol;
use App\Models\Comunicacion\EnvioCorreo;
use App\Models\Comunicacion\PlantillaCorreo;
use App\Models\Seguridad\Invitacion;
use App\Models\Seguridad\Rol;
use App\Models\Seguridad\Usuario;
use App\Notifications\Acceso\CodigoDeVerificacion;
use App\Notifications\Acceso\InvitacionEnviada;
use App\Notifications\Acceso\RestablecerPassword;
use App\Services\Acceso\GestorSesiones;
use App\Services\Comunicacion\PlantillasDeCorreo;
use App\Services\Plataforma\Configuracion\Ajustes;

class PlantillasDeCorreoTest extends PruebaDeConfiguracionAdmin
{
    private function plantillas(): PlantillasDeCorreo
    {
        return app(PlantillasDeCorreo::class);
    }

    // --- renderizar ---------------------------------------------------------

    public function test_renderizar_pone_las_variables_en_asunto_y_cuerpo(): void
    {
        $texto = $this->plantillas()->renderizar('activacion', ['nombre' => 'Paolo', 'taller' => 'Mono Branding', 'enlace' => 'https://crokis.test/a']);

        $this->assertSame('Activá tu cuenta de Mono Branding en Crokis Pro', $texto['asunto']);
        $this->assertStringStartsWith('Hola Paolo, ya creamos el taller Mono Branding en Crokis Pro.', $texto['cuerpo']);
    }

    public function test_renderizar_escapa_el_html_de_los_valores(): void
    {
        $texto = $this->plantillas()->renderizar('activacion', ['nombre' => '<b>Ana</b>', 'taller' => 'Tintas & Co "Sur"']);

        $this->assertStringContainsString('&lt;b&gt;Ana&lt;/b&gt;', $texto['cuerpo']);
        $this->assertStringContainsString('Tintas &amp; Co &quot;Sur&quot;', $texto['asunto']);
    }

    public function test_un_valor_nunca_se_vuelve_a_interpretar_como_variable(): void
    {
        $texto = $this->plantillas()->renderizar('activacion', ['nombre' => '{taller}', 'taller' => 'Mono Branding']);

        $this->assertStringStartsWith('Hola {taller}, ya creamos el taller Mono Branding', $texto['cuerpo']);
    }

    public function test_sin_plantilla_o_con_la_plantilla_apagada_no_hay_texto(): void
    {
        $this->assertNull($this->plantillas()->renderizar('no_existe', []));

        PlantillaCorreo::query()->where('clave', 'stock')->update(['activo' => false]);

        $this->assertNull($this->plantillas()->renderizar('stock', ['nombre' => 'Ana']));
    }

    public function test_las_variables_que_no_se_dan_quedan_como_estan(): void
    {
        $texto = $this->plantillas()->renderizar('entrega', ['nombre' => 'Ana']);

        $this->assertStringContainsString('el pedido {pedido} de {cliente}', $texto['cuerpo']);
    }

    public function test_detecta_las_variables_que_la_plantilla_no_declara(): void
    {
        $this->assertSame(['{otra}'], $this->plantillas()->variablesNoDeclaradas('Hola {nombre} {otra} {nombre}', ['{nombre}', '{enlace}']));
        $this->assertSame([], $this->plantillas()->variablesNoDeclaradas('Sin variables {}', ['{nombre}']));
    }

    // --- Las notificaciones de acceso usan la plantilla -----------------------

    public function test_el_correo_de_recuperar_sale_de_la_plantilla_activa(): void
    {
        $ana = Usuario::factory()->create(['nombre' => 'Ana Gómez'])->refresh();

        PlantillaCorreo::query()->where('clave', 'recuperar')->update(['asunto' => 'Cambiá tu clave, {nombre}', 'cuerpo' => "Hola {nombre}, pediste una clave nueva.\nSi no fuiste vos, ignorá este correo."]);

        $correo = (new RestablecerPassword('token-1'))->toMail($ana);

        $this->assertSame('Cambiá tu clave, Ana', $correo->subject);
        $this->assertSame('Hola Ana,', $correo->greeting);
        $this->assertSame(['Pediste una clave nueva.', 'Si no fuiste vos, ignorá este correo.'], $correo->introLines);
        $this->assertSame('Crear contraseña nueva', $correo->actionText);
        $this->assertStringContainsString('token-1', $correo->actionUrl);
    }

    public function test_sin_plantilla_activa_el_correo_de_recuperar_usa_el_texto_de_siempre(): void
    {
        $ana = Usuario::factory()->create(['nombre' => 'Ana Gómez'])->refresh();

        PlantillaCorreo::query()->where('clave', 'recuperar')->delete();

        $correo = (new RestablecerPassword('token-1'))->toMail($ana);

        $this->assertSame('Restablecé tu contraseña de Crokis Pro', $correo->subject);
        $this->assertSame('Hola Ana,', $correo->greeting);
        $this->assertContains('Recibimos una solicitud para cambiar tu contraseña.', $correo->introLines);
    }

    public function test_la_invitacion_a_un_dueno_nuevo_usa_activacion_y_la_de_un_empleado_usa_invitacion(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Mono Branding']);
        $dueno = $this->duenoDe($taller);
        $marta = $this->crearMiembro($taller, ClaveRol::Ventas);
        $marta->forceFill(['nombre' => 'Marta Cifuentes'])->save();
        $nuevo = Usuario::factory()->create(['nombre' => 'Rodrigo Silva'])->refresh();

        $deLaPlataforma = $this->invitacion($nuevo, $taller, ClaveRol::Dueno, $this->admin);
        $activacion = (new InvitacionEnviada($deLaPlataforma, 'tok-a'))->toMail($nuevo);

        $this->assertSame('Activá tu cuenta de Mono Branding en Crokis Pro', $activacion->subject);
        $this->assertSame('Hola Rodrigo,', $activacion->greeting);
        $this->assertStringStartsWith('Ya creamos el taller Mono Branding en Crokis Pro.', $activacion->introLines[0]);

        $deUnEmpleado = $this->invitacion($nuevo, $taller, ClaveRol::Operario, $marta->refresh());
        $invitacion = (new InvitacionEnviada($deUnEmpleado, 'tok-b'))->toMail($nuevo);

        $this->assertSame('Marta te invitó a Mono Branding', $invitacion->subject);
        $this->assertSame('Hola,', $invitacion->greeting);
        $this->assertStringContainsString('te invitó a trabajar en Mono Branding con el rol de Operario', $invitacion->introLines[0]);

        // Con la plantilla de la invitación apagada, vuelve el texto de siempre.
        PlantillaCorreo::query()->where('clave', 'invitacion')->delete();
        $siempre = (new InvitacionEnviada($deUnEmpleado, 'tok-b'))->toMail($nuevo);

        $this->assertStringContainsString('Marta Cifuentes te invitó a trabajar en Mono Branding', $siempre->introLines[0]);
        $this->assertNotNull($dueno);
    }

    public function test_un_nombre_de_taller_no_inyecta_html_ni_enlaces_en_el_correo(): void
    {
        $taller = $this->crearTaller(['nombre' => 'Tintas & Co <b>[Entrá acá](https://malo.test)</b>']);
        $nuevo = Usuario::factory()->create()->refresh();

        $correo = (new InvitacionEnviada($this->invitacion($nuevo, $taller, ClaveRol::Dueno, $this->admin), 'tok'))->toMail($nuevo);

        // El asunto es texto plano: el nombre va tal cual.
        $this->assertSame('Activá tu cuenta de Tintas & Co <b>[Entrá acá](https://malo.test)</b> en Crokis Pro', $correo->subject);

        // El cuerpo lo escapa el mailer: acá solo se neutraliza el Markdown, sin escapar el HTML dos veces.
        $this->assertStringContainsString('Tintas & Co <b>\\[Entrá acá\\]\\(https://malo.test\\)</b>', $correo->introLines[0]);

        $html = (string) $correo->render();

        $this->assertStringContainsString('Tintas &amp; Co &lt;b&gt;[Entrá acá](https://malo.test)&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('href="https://malo.test"', $html);
        $this->assertStringNotContainsString('<b>[', $html);
    }

    public function test_la_invitacion_al_equipo_interno_no_tiene_plantilla(): void
    {
        $nuevo = Usuario::factory()->interno(ClaveRol::Soporte)->create()->refresh();

        $correo = (new InvitacionEnviada($this->invitacion($nuevo, null, ClaveRol::Soporte, $this->admin), 'tok'))->toMail($nuevo);

        $this->assertSame('Te invitaron al equipo de Crokis Pro', $correo->subject);
    }

    public function test_los_correos_salen_con_el_remitente_de_configuracion(): void
    {
        $ana = Usuario::factory()->create()->refresh();

        app(Ajustes::class)->escribir(['remitente_nombre' => 'Crokis Avisos', 'remitente_correo' => 'avisos@crokis.com']);

        foreach ([new RestablecerPassword('t'), new CodigoDeVerificacion('123456', 5)] as $aviso) {
            $this->assertSame(['avisos@crokis.com', 'Crokis Avisos'], $aviso->toMail($ana)->from);
        }
    }

    // --- Cada envío real deja su fila -----------------------------------------

    public function test_cada_correo_que_sale_deja_su_fila_con_la_plantilla_y_el_taller(): void
    {
        $taller = $this->crearTaller();
        $nuevo = Usuario::factory()->create()->refresh();

        $nuevo->notify(new RestablecerPassword('t-1'));
        $nuevo->notify(new CodigoDeVerificacion('123456', 5));
        $nuevo->notify(new InvitacionEnviada($this->invitacion($nuevo, $taller, ClaveRol::Dueno, $this->admin), 't-2'));

        $filas = EnvioCorreo::query()->orderBy('id')->get();

        $this->assertSame(['recuperar', 'codigo', 'activacion'], $filas->pluck('clave')->all());
        $this->assertSame([$nuevo->correo], $filas->pluck('destinatario')->unique()->all());
        $this->assertSame([false], $filas->pluck('es_prueba')->unique()->all());
        $this->assertSame('enviado', $filas->first()->estado);

        $this->assertSame(PlantillaCorreo::query()->where('clave', 'recuperar')->value('id'), $filas[0]->plantilla_id);
        $this->assertNull($filas[1]->plantilla_id);
        $this->assertNull($filas[0]->taller_id);
        $this->assertSame($taller->getKey(), $filas[2]->taller_id);
        $this->assertCount(3, app('mailer')->getSymfonyTransport()->messages());
    }

    private function invitacion(Usuario $usuario, $taller, ClaveRol $rol, Usuario $invitador): Invitacion
    {
        $invitacion = Invitacion::query()->create([
            'token_hash' => GestorSesiones::hash('token-de-prueba-'.$usuario->id.'-'.$rol->value),
            'usuario_id' => $usuario->id,
            'taller_id' => $taller?->getKey(),
            'rol_id' => Rol::porClave($rol)->getKey(),
            'invitado_por_id' => $invitador->getKey(),
            'envios' => 1,
            'ultimo_envio_at' => now(),
            'expira_at' => now()->addDays(7),
        ]);

        return $invitacion->load(['taller', 'rol', 'invitadoPor']);
    }
}
