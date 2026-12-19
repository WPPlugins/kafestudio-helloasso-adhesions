<?php
/**
 * Où ranger les adhésions synchronisées. En production : Storage\MemberRepository
 * (tables WordPress). En test : un stockage en mémoire.
 */

namespace KafeStudio\HelloAsso\Sync;

defined( 'ABSPATH' ) || exit;

interface MemberStore {

	/**
	 * Crée ou met à jour l'adhésion (repérée par item_id) et la fiche de l'adhérent.
	 *
	 * @param array $membership Voir Domain\ItemMapper::map().
	 * @return array{member_id:int,status:string} status : created, updated ou unchanged.
	 */
	public function saveMembership( array $membership ): array;
}
