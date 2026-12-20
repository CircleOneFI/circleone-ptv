<?php

/**
 * Steps of a sync run, in order. The state option stores the current step as
 * its string value so a run survives between cron ticks.
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

enum Ptv_Sync_Step: string {

	case Services      = 'services';
	case Connections   = 'connections';
	case Channels      = 'channels';
	case Gds           = 'gds';
	case Organizations = 'organizations';
	case Codes         = 'codes';
	case Archived      = 'archived';
	case Translate     = 'translate';
	case Cleanup       = 'cleanup';
	case Done          = 'done';

	/**
	 * The step that follows this one in a run of the given mode. Full runs
	 * have nothing to archive, and incremental runs never delete unseen posts.
	 */
	public function next( Ptv_Sync_Mode $mode ): self {
		$cases = self::cases();
		$index = array_search( $this, $cases, true );
		$next  = $cases[ min( $index + 1, count( $cases ) - 1 ) ];
		if ( $next === self::Archived && $mode === Ptv_Sync_Mode::Full ) {
			return self::Translate;
		}
		if ( $next === self::Cleanup && $mode === Ptv_Sync_Mode::Incremental ) {
			return self::Done;
		}
		return $next;
	}
}
