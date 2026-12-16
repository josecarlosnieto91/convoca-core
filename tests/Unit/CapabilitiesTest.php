<?php
namespace Convoca\Core\Tests;

use PHPUnit\Framework\TestCase;

class CapabilitiesTest extends TestCase
{
    private function loadClass(): void
    {
        require_once dirname(__DIR__, 2) . '/includes/Capabilities.php';
    }

    protected function setUp(): void
    {
        $this->loadClass();
    }

    /**
     * No deja el usuario de la prueba puesto para las siguientes clases.
     */
    protected function tearDown(): void
    {
        // También los posts y usuarios falsos: el id 10 se colaba en EmailLinksTest con
        // `--order-by=random` y allí un post sin `post_status` rompía la firma `?WP_Post` (core#153).
        unset( $GLOBALS['_test_user_id'], $GLOBALS['_test_users'], $GLOBALS['_test_posts'], $GLOBALS['_wp_stores']['users'] );
    }

    public function test_un_monitor_no_edita_ni_borra_entradas(): void
    {
        $GLOBALS['_test_users'][5] = (object) array( 'ID' => 5, 'roles' => array( 'monitor_actividad' ) );
        $GLOBALS['_test_posts'][10] = (object) array( 'ID' => 10, 'post_type' => 'post', 'post_author' => 2 );

        foreach ( array( 'edit_post', 'delete_post', 'publish_post' ) as $cap ) {
            $this->assertSame(
                array( 'do_not_allow' ),
                \Convoca\Core\Capabilities::limitar_monitor( array( 'edit_others_posts' ), $cap, 5, array( 10 ) ),
                "un monitor no puede $cap una entrada"
            );
        }
    }

    /**
     * Por REST, un monitor no puede crear ni publicar una entrada del blog.
     *
     * `POST /wp/v2/posts` pide `edit_posts` y `publish_posts`, que son primitivas sin objeto: el
     * corte de `map_meta_cap` no llegaba y el monitor publicaba en la portada (core#104).
     */
    public function test_un_monitor_no_puede_crear_entradas_por_rest(): void
    {
        $GLOBALS['_test_user_id'] = 5;
        $GLOBALS['_wp_stores']['users'][5] = array( 'roles' => array( 'monitor_actividad' ) );

        $resultado = \Convoca\Core\Capabilities::bloquear_alta_de_entrada( (object) array( 'post_title' => 'Hola' ), null );

        $this->assertInstanceOf( \WP_Error::class, $resultado );
        $this->assertSame( 'convoca_monitor_no_publica', $resultado->get_error_code() );
    }

    /**
     * Y a quien no es monitor no se le corta nada.
     */
    public function test_un_editor_si_puede_crear_entradas(): void
    {
        $GLOBALS['_test_user_id'] = 6;
        $GLOBALS['_wp_stores']['users'][6] = array( 'roles' => array( 'editor' ) );

        $entrada = (object) array( 'post_title' => 'Hola' );

        $this->assertSame( $entrada, \Convoca\Core\Capabilities::bloquear_alta_de_entrada( $entrada, null ) );
    }

    public function test_un_monitor_sigue_editando_actividades(): void
    {
        $GLOBALS['_test_users'][5] = (object) array( 'ID' => 5, 'roles' => array( 'monitor_actividad' ) );
        $GLOBALS['_test_posts'][11] = (object) array( 'ID' => 11, 'post_type' => 'actividad', 'post_author' => 2 );

        $this->assertSame(
            array( 'edit_others_posts' ),
            \Convoca\Core\Capabilities::limitar_monitor( array( 'edit_others_posts' ), 'edit_post', 5, array( 11 ) )
        );
    }

    public function test_un_administrador_no_queda_limitado(): void
    {
        $GLOBALS['_test_users'][1] = (object) array( 'ID' => 1, 'roles' => array( 'administrator' ) );
        $GLOBALS['_test_posts'][10] = (object) array( 'ID' => 10, 'post_type' => 'post', 'post_author' => 2 );

        $this->assertSame(
            array( 'edit_others_posts' ),
            \Convoca\Core\Capabilities::limitar_monitor( array( 'edit_others_posts' ), 'edit_post', 1, array( 10 ) )
        );
    }

    public function test_get_all_returns_array(): void
    {
        $caps = \Convoca\Core\Capabilities::get_all();
        $this->assertIsArray($caps);
        $this->assertNotEmpty($caps);
    }

    public function test_get_all_structure(): void
    {
        $caps = \Convoca\Core\Capabilities::get_all();
        foreach ($caps as $cap_name => $config) {
            $this->assertIsString($cap_name);
            $this->assertArrayHasKey('description', $config);
            $this->assertArrayHasKey('roles', $config);
            $this->assertIsArray($config['roles']);
            $this->assertNotEmpty($config['roles']);
        }
    }

    public function test_admin_has_manage_webhooks(): void
    {
        $caps = \Convoca\Core\Capabilities::get_all();
        $found = false;
        foreach ($caps as $cap_name => $config) {
            if ($cap_name === 'convoca_manage_webhooks') {
                $this->assertContains('administrator', $config['roles']);
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'convoca_manage_webhooks should exist and be assigned to admin');
    }

    public function test_convoca_caps_have_admin_role(): void
    {
        $caps = \Convoca\Core\Capabilities::get_all();
        foreach ($caps as $cap_name => $config) {
            if (str_starts_with($cap_name, 'convoca_')) {
                $this->assertContains(
                    'administrator',
                    $config['roles'],
                    "Admin should have $cap_name"
                );
            }
        }
    }

    public function test_subscriber_has_no_convoca_caps(): void
    {
        $caps = \Convoca\Core\Capabilities::get_all();
        foreach ($caps as $cap_name => $config) {
            $this->assertNotContains('subscriber', $config['roles'], "$cap_name should not be assigned to subscriber");
        }
    }

    public function test_export_members_is_admin_only(): void
    {
        $caps = \Convoca\Core\Capabilities::get_all();
        $this->assertArrayHasKey('convoca_export_members', $caps);
        $this->assertEquals(['administrator'], $caps['convoca_export_members']['roles']);
    }

    public function test_get_all_returns_expected_capabilities(): void
    {
        $caps = \Convoca\Core\Capabilities::get_all();
        $expected = [
            'gestionar_mis_turnos',
            'convoca_shifts_manage_turnos',
            'convoca_manage_checkin',
            'convoca_manage_webhooks',
            'common_view_logs',
        ];
        foreach ($expected as $cap) {
            $this->assertArrayHasKey($cap, $caps, "Missing capability: $cap");
        }
    }

    /**
     * Las pantallas del blog se le cierran al monitor, y las suyas NO (core#148).
     *
     * El rol conserva `edit_posts` porque actividades y cursos se registran con
     * `capability_type => 'post'`; lo que se corta es el blog.
     *
     * @dataProvider pantallas
     */
    public function test_las_pantallas_del_blog_se_cierran_al_monitor(string $pagenow, string $tipo, bool $bloqueada): void
    {
        $this->assertSame(
            $bloqueada,
            \Convoca\Core\Capabilities::es_pantalla_de_blog($pagenow, $tipo),
            "$pagenow ($tipo)"
        );
    }

    /**
     * Casos de pantalla y veredicto.
     *
     * @return array<string, array{0:string,1:string,2:bool}>
     */
    public static function pantallas(): array
    {
        return [
            'listado del blog'            => ['edit.php', 'post', true],
            'listado sin post_type'       => ['edit.php', '', true],
            'listado de actividades'      => ['edit.php', 'actividad', false],
            'listado de turnos'           => ['edit.php', 'centro_turno', false],
            'listado de cursos'           => ['edit.php', 'curso', false],
            'editor de entrada'           => ['post-new.php', 'post', true],
            'medios'                      => ['upload.php', 'post', true],
            'comentarios'                 => ['edit-comments.php', 'post', true],
            'escritorio'                  => ['index.php', 'post', false],
            'ajustes'                     => ['options-general.php', 'post', false],
        ];
    }
}
