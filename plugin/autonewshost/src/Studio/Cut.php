<?php
/**
 * The cut: which camera shows a block, how long a shot stays, and which transition is allowed.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Script\Segment;

defined( 'ABSPATH' ) || exit;

/**
 * A cut is the order of the pictures of an episode. It is built from rules, never from a model: the
 * same script with the same rules gives the same cut, so a person can check it before it goes on air.
 *
 * The standard cut is the one the renderer has always taken: every block shows the scene that
 * `Show\Scenes` gives it, and an establishing shot stands over the beginning of a block (the
 * renderers hold it for INSERT seconds). A rule per section kind may name another camera and a longer
 * hold; a person may also give one block of one episode its own camera (the manual assignment).
 *
 * What the renderer of this version really does is the hard cut: a shot changes from one picture to
 * the next. A dissolve is therefore not offered, and a rule that asks for one is refused instead of
 * being promised and not delivered (issue #92).
 */
final class Cut {

        /**
         * A hard cut: one picture, then the next. The only transition the renderers make.
         */
        public const CUT = 'cut';

        /**
         * Fades from one picture to the next. Named so that a rule can say it is not available.
         */
        public const DISSOLVE = 'dissolve';

        /**
         * Kind of the blocks without a role of their own. Their camera comes from the script.
         */
        public const STANDARD = 'standard';

        /**
         * Post meta of the show: the cut of one of its episodes, by episode id.
         */
        public const META = '_anh_cut';

        /**
         * Transitions that this version can make.
         */
        public const TRANSITIONS = array( self::CUT );

        /**
         * Seconds an establishing shot stands over the beginning of a block. `Render\Avatar\Production::INSERT`
         * and `worker/anh_render/pipeline.py` (INSERT_SECONDS) hold it this long.
         */
        public const INSERT = 2.5;

        /**
         * Shortest and longest hold a person may ask for, in seconds.
         */
        public const SHORTEST = 1;
        public const LONGEST  = 10;

        /**
         * Camera of each section kind in the standard cut. The same list as `Show\Scenes::ROLES`.
         */
        public const SHOTS = array(
                'known'      => 'screen',
                'open'       => 'desk',
                'outlook'    => 'screen',
                'agreement'  => 'screen',
                'difference' => 'desk',
                'question'   => 'close',
                'answer'     => 'close',
                'facts'      => 'close',
                'round'      => 'close',
                'position'   => 'close',
                'summary'    => 'close',
                'analysis'   => 'desk',
                'comment'    => 'desk',
                'counter'    => 'desk',
        );

        /**
         * The shortest time a shot of each kind stays, in seconds. A rule may only make it longer, so
         * that no boundary of the renderer becomes shorter or falls away (issue #92).
         *
         * @return array<string,float>
         */
        public static function floors(): array {
                $floors = array_fill_keys( Repository::SCENES, (float) self::INSERT );
                foreach ( Seating::MIN_SECONDS as $shot => $seconds ) {
                        $floors[ $shot ] = (float) $seconds;
                }
                return $floors;
        }

        /**
         * The standard cut, one rule per section kind.
         *
         * @return array<string,array{shot:string,min:float,transition:string}>
         */
        public static function standard(): array {
                $floors = self::floors();
                $rules  = array();
                foreach ( self::SHOTS as $kind => $shot ) {
                        $rules[ $kind ] = array(
                                'shot'       => $shot,
                                'min'        => $floors[ $shot ] ?? (float) self::INSERT,
                                'transition' => self::CUT,
                        );
                }
                return $rules;
        }

        /**
         * The rules of a cut: the standard ones, each replaced by its own rule where there is one.
         *
         * @param array<string,mixed> $own Rules of the episode, as stored.
         * @return array<string,array{shot:string,min:float,transition:string,own:bool}>
         */
        public static function rules( array $own ): array {
                $rules = self::standard();
                foreach ( $rules as $kind => $rule ) {
                        $rules[ $kind ]['own'] = false;
                }
                foreach ( $own as $kind => $rule ) {
                        if ( ! is_string( $kind ) || ! is_array( $rule ) ) {
                                continue;
                        }
                        $base = $rules[ $kind ] ?? array(
                                'shot'       => '',
                                'min'        => (float) self::INSERT,
                                'transition' => self::CUT,
                                'own'        => false,
                        );
                        $rules[ $kind ] = array(
                                'shot'       => self::shot( $rule['shot'] ?? '', $base['shot'] ),
                                'min'        => self::seconds( $rule['min'] ?? null, (float) $base['min'] ),
                                'transition' => self::transition( $rule['transition'] ?? self::CUT ),
                                'own'        => true,
                        );
                }
                return $rules;
        }

        /**
         * The cut of one episode, block by block. The same script and the same settings give the same
         * list, every time (issue #92: reproducibel).
         *
         * @param array<int,array<string,mixed>> $blocks  Blocks with `type`, `role`, `scene`, `insert`.
         * @param array<string,mixed>            $own     Rules of the episode, as stored.
         * @param array<int,string>              $cameras Camera of each block that a person gave it.
         * @return array<int,array<string,mixed>>
         */
        public static function blocks( array $blocks, array $own, array $cameras ): array {
                $rules = self::rules( $own );
                $out   = array();
                foreach ( array_values( $blocks ) as $index => $block ) {
                        $role  = (string) ( $block['role'] ?? '' );
                        $kind  = isset( $rules[ $role ] ) ? $role : '';
                        $shot  = (string) ( $block['scene'] ?? '' );
                        $rule  = '' !== $kind ? $rules[ $kind ] : null;
                        $by    = 'standard';
                        if ( '' !== $kind && ! empty( $rule['own'] ) ) {
                                if ( (string) $rule['shot'] !== ( self::SHOTS[ $kind ] ?? '' ) ) {
                                        $shot = (string) $rule['shot'];
                                        $by   = 'rule';
                                }
                        }
                        $manual = (string) ( $cameras[ $index ] ?? '' );
                        if ( '' !== $manual ) {
                                $shot = $manual;
                                $by   = 'person';
                        }
                        $out[] = array(
                                'block'      => $index,
                                'type'       => (string) ( $block['type'] ?? '' ),
                                'role'       => $role,
                                'kind'       => $kind,
                                'automatic'  => (string) ( $block['scene'] ?? '' ),
                                'camera'     => $shot,
                                'insert'     => (string) ( $block['insert'] ?? '' ),
                                'min'        => null !== $rule ? (float) $rule['min'] : self::floors()[ $shot ] ?? (float) self::INSERT,
                                'transition' => null !== $rule ? (string) $rule['transition'] : self::CUT,
                                'by'         => $by,
                        );
                }
                return $out;
        }

        /**
         * The same job with the cut of its episode: the camera a person gave a block, and the rules.
         *
         * Nothing happens without an own rule or a manual camera, so every job that was made before
         * this exists renders as it did. The values travel in job.json as `studio.cut`, so that a
         * renderer that keeps a shot longer can read them without asking the episode again.
         *
         * @param array<string,mixed> $job job.json.
         * @return array<string,mixed>
         */
        public static function apply( array $job ): array {
                $segments = $job['segments'] ?? null;
                if ( ! is_array( $segments ) || ! $segments ) {
                        return $job;
                }
                $show    = (int) ( $job['show_id'] ?? 0 );
                $episode = (int) ( $job['episode_id'] ?? 0 );
                $own     = self::settings( $show, $episode );
                if ( ! $own['rules'] && ! $own['cameras'] ) {
                        return $job;
                }
                $studio  = (array) ( $job['studio'] ?? array() );
                $cameras = array_flip( self::known( array_keys( (array) ( $studio['scenes'] ?? array() ) ) ) );
                $manual  = array_filter( $own['cameras'], static fn( string $scene ): bool => isset( $cameras[ $scene ] ) );
                $blocks  = self::blocks( array_map( static fn( $segment ): array => is_array( $segment ) ? $segment : array(), $segments ), $own['rules'], $manual );
                foreach ( $blocks as $index => $block ) {
                        if ( 'standard' === $block['by'] ) {
                                continue;
                        }
                        $segments[ $index ]['scene'] = $block['camera'];
                }
                $job['segments']      = $segments;
                $job['studio']        = $studio + array(
                        'cut' => array(
                                'insert'      => self::INSERT,
                                'transitions' => self::TRANSITIONS,
                                'rules'       => self::rules( $own['rules'] ),
                        ),
                );
                return $job;
        }

        /**
         * Checks what a person sends for one episode. An empty list of both is the way back to the
         * standard cut, and is taken.
         *
         * @param mixed             $input   Body of the request.
         * @param array<int,string> $cameras Cameras the studio offers.
         * @param int               $blocks  Number of blocks in the script.
         */
        public static function check( mixed $input, array $cameras, int $blocks ): ?\WP_Error {
                if ( ! is_array( $input ) ) {
                        return new \WP_Error( 'anh_cut_invalid', __( 'The cut has to be an object with rules and cameras.', 'autonewshost' ) );
                }
                $rules   = $input['rules'] ?? array();
                $manual  = $input['cameras'] ?? array();
                if ( ! is_array( $rules ) || ! is_array( $manual ) ) {
                        return new \WP_Error( 'anh_cut_invalid', __( 'The cut has to be an object with rules and cameras.', 'autonewshost' ) );
                }
                if ( $manual && ! $cameras ) {
                        return new \WP_Error( 'anh_cut_cameras', __( 'This studio has no cameras yet. Make the pictures of its scenes first.', 'autonewshost' ) );
                }
                $floors = self::floors();
                foreach ( $rules as $kind => $rule ) {
                        if ( ! is_string( $kind ) || ! isset( self::SHOTS[ $kind ] ) ) {
                                return new \WP_Error(
                                        'anh_cut_kind',
                                        /* translators: %s: kind of a section. */
                                        sprintf( __( 'There is no section kind "%s".', 'autonewshost' ), is_scalar( $kind ) ? (string) $kind : '' )
                                );
                        }
                        if ( ! is_array( $rule ) ) {
                                return new \WP_Error( 'anh_cut_invalid', __( 'The cut has to be an object with rules and cameras.', 'autonewshost' ) );
                        }
                        $shot = (string) ( $rule['shot'] ?? self::SHOTS[ $kind ] );
                        if ( ! in_array( $shot, Repository::SCENES, true ) ) {
                                return new \WP_Error(
                                        'anh_cut_shot',
                                        /* translators: %s: camera. */
                                        sprintf( __( 'Unknown camera: %s.', 'autonewshost' ), $shot )
                                );
                        }
                        if ( $cameras && ! in_array( $shot, $cameras, true ) ) {
                                return new \WP_Error(
                                        'anh_cut_shot',
                                        /* translators: %s: camera. */
                                        sprintf( __( 'The studio has no camera "%s" yet.', 'autonewshost' ), $shot )
                                );
                        }
                        $transition = (string) ( $rule['transition'] ?? self::CUT );
                        if ( ! in_array( $transition, self::TRANSITIONS, true ) ) {
                                return new \WP_Error(
                                        'anh_cut_transition',
                                        /* translators: %s: transition. */
                                        sprintf( __( 'The transition "%s" is not available: the renderer cuts from one picture to the next.', 'autonewshost' ), $transition )
                                );
                        }
                        if ( array_key_exists( 'min', $rule ) ) {
                                if ( ! is_int( $rule['min'] ) && ! ( is_string( $rule['min'] ) && preg_match( '/^\d+$/', $rule['min'] ) ) ) {
                                        return new \WP_Error( 'anh_cut_min', __( 'The shortest hold has to be a whole number of seconds.', 'autonewshost' ) );
                                }
                                $min   = (int) $rule['min'];
                                $floor = (int) ceil( $floors[ $shot ] ?? self::INSERT );
                                if ( $min < $floor ) {
                                        return new \WP_Error(
                                                'anh_cut_min',
                                                /* translators: 1: camera, 2: seconds. */
                                                sprintf( __( 'A shot on camera "%1$s" stays at least %2$d seconds; a rule may only make it longer.', 'autonewshost' ), $shot, $floor )
                                        );
                                }
                                if ( $min > self::LONGEST ) {
                                        return new \WP_Error(
                                                'anh_cut_min',
                                                /* translators: %d: seconds. */
                                                sprintf( __( 'A shot stays at most %d seconds.', 'autonewshost' ), self::LONGEST )
                                        );
                                }
                        }
                }
                foreach ( $manual as $block => $scene ) {
                        $number = is_int( $block ) || ( is_string( $block ) && preg_match( '/^\d+$/', $block ) ) ? (int) $block : -1;
                        if ( $number < 0 || $number >= $blocks ) {
                                return new \WP_Error(
                                        'anh_cut_block',
                                        /* translators: %d: number of the block. */
                                        sprintf( __( 'This episode has no block %d.', 'autonewshost' ), $number )
                                );
                        }
                        if ( '' === (string) $scene ) {
                                continue;
                        }
                        if ( ! in_array( (string) $scene, $cameras, true ) ) {
                                return new \WP_Error(
                                        'anh_cut_shot',
                                        /* translators: %s: camera. */
                                        sprintf( __( 'The studio has no camera "%s" yet.', 'autonewshost' ), (string) $scene )
                                );
                        }
                }
                return null;
        }

        /**
         * The cut of an episode as stored: own rules and the cameras a person gave the blocks.
         *
         * @param int $show    Show.
         * @param int $episode Episode.
         * @return array{rules:array<string,mixed>,cameras:array<int,string>}
         */
        public static function settings( int $show, int $episode ): array {
                $stored = $show && $episode ? get_post_meta( $show, self::key( $episode ), true ) : array();
                $stored = is_array( $stored ) ? $stored : array();
                $rules  = (array) ( $stored['rules'] ?? array() );
                $manual = array();
                foreach ( (array) ( $stored['cameras'] ?? array() ) as $block => $scene ) {
                        if ( '' !== (string) $scene ) {
                                $manual[ (int) $block ] = (string) $scene;
                        }
                }
                return array(
                        'rules'   => $rules,
                        'cameras' => $manual,
                );
        }

        /**
         * Stores the cut of one episode. Nothing to store means the standard cut comes back.
         *
         * @param int                 $show    Show.
         * @param int                 $episode Episode.
         * @param array<string,mixed> $data    Rules and cameras, already checked.
         */
        public static function save( int $show, int $episode, array $data ): void {
                if ( ! $show || ! $episode ) {
                        return;
                }
                $manual = array();
                foreach ( (array) ( $data['cameras'] ?? array() ) as $block => $scene ) {
                        if ( '' !== (string) $scene ) {
                                $manual[ (int) $block ] = (string) $scene;
                        }
                }
                ksort( $manual );
                $rules = (array) ( $data['rules'] ?? array() );
                ksort( $rules );
                if ( ! $rules && ! $manual ) {
                        self::forget( $show, $episode );
                        return;
                }
                update_post_meta(
                        $show,
                        self::key( $episode ),
                        array(
                                'rules'   => $rules,
                                'cameras' => $manual,
                        )
                );
        }

        /**
         * Forgets the cut of an episode: when a person resets it, or when the episode is deleted.
         *
         * @param int $show    Show.
         * @param int $episode Episode.
         */
        public static function forget( int $show, int $episode ): void {
                if ( $show && $episode ) {
                        delete_post_meta( $show, self::key( $episode ) );
                }
        }

        /**
         * The cameras a studio offers: the scenes it has a picture for.
         *
         * @param int $studio Studio, 0 for the standard studio.
         * @return array<int,string> Ids of the cameras, in the order of Repository::SCENES.
         */
        public static function cameras( int $studio ): array {
                $data = RenderData::data( $studio );
                return self::known( array_keys( (array) ( $data['scenes'] ?? array() ) ) );
        }

        /**
         * Names of the cameras, for the workspace.
         *
         * @return array<string,string>
         */
        public static function camera_labels(): array {
                return Repository::scene_labels();
        }

        /**
         * Key of the post meta of one episode.
         *
         * @param int $episode Episode.
         */
        private static function key( int $episode ): string {
                return self::META . '_' . $episode;
        }

        /**
         * The cameras among the scenes of a studio, in the order of the repository.
         *
         * @param array<int|string,mixed> $scenes Scenes of a studio.
         * @return array<int,string>
         */
        private static function known( array $scenes ): array {
                $out = array();
                foreach ( Repository::SCENES as $scene ) {
                        if ( in_array( $scene, array_map( 'strval', $scenes ), true ) ) {
                                $out[] = $scene;
                        }
                }
                return $out;
        }

        /**
         * A camera of a rule, the standard one if it does not name one.
         *
         * @param mixed  $shot   Camera from a stored rule.
         * @param string $usual  Standard camera.
         */
        private static function shot( mixed $shot, string $usual ): string {
                return is_string( $shot ) && in_array( $shot, Repository::SCENES, true ) ? $shot : $usual;
        }

        /**
         * Seconds of a stored rule.
         *
         * @param mixed $min  Seconds from a stored rule.
         * @param float $usual Standard.
         */
        private static function seconds( mixed $min, float $usual ): float {
                if ( is_int( $min ) || is_float( $min ) ) {
                        return (float) $min;
                }
                return is_string( $min ) && preg_match( '/^\d+$/', $min ) ? (float) $min : $usual;
        }

        /**
         * A stored transition, the hard cut if it is not one this version can make.
         *
         * @param mixed $transition Transition from a stored rule.
         */
        private static function transition( mixed $transition ): string {
                return is_string( $transition ) && in_array( $transition, self::TRANSITIONS, true ) ? $transition : self::CUT;
        }
}
