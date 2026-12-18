<?php

/**
 * How a sync run selects content: everything, or only what changed since the
 * last successful run (ADR-0002).
 *
 * @package CircleOnePtv
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

enum Ptv_Sync_Mode: string {

	case Full        = 'full';
	case Incremental = 'incremental';
}
