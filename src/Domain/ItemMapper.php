<?php
/**
 * Transforme un « article » HelloAsso (GET /items/{id} ou liste des articles d'un
 * formulaire, avec withDetails=true) en adhésion prête à enregistrer.
 *
 * Dans HelloAsso, l'adhérent est le « user » de l'article (prénom, nom) ; le
 * « payer » est la personne qui a payé, qui peut être un parent qui inscrit toute
 * sa famille. L'e-mail de l'adhérent n'existe que si le formulaire le demande en
 * champ complémentaire : à défaut, on garde celui du payeur.
 */

namespace KafeStudio\HelloAsso\Domain;

defined( 'ABSPATH' ) || exit;

final class ItemMapper {

	/** États où l'adhésion est payée (ou saisie à la main par l'association) et valable. */
	public const VALID_STATES = [ 'Processed', 'Registered' ];

	// Noms des champs complémentaires reconnus (formulaires en français ou en anglais).
	private const EMAIL_FIELD = '/e-?mail|courriel|adresse (é|e)lectronique/iu';
	private const PHONE_FIELD = '/t(é|e)l(é|e)phone|portable|mobile|\btel\b|\btél\b|phone|\bcell\b/iu';
	private const BIRTH_FIELD = '/naissance|birth|\bdob\b/iu';

	public static function isValidState( string $state ): bool {
		return in_array( $state, self::VALID_STATES, true );
	}

	/**
	 * @param array $item Article HelloAsso.
	 * @param array $rule Règle de validité du formulaire (voir Validity::until).
	 * @return array|null Null si l'article n'est pas une adhésion (don, option, produit…).
	 */
	public static function map( array $item, array $rule, \DateTimeZone $tz ): ?array {
		$type = (string) ( $item['type'] ?? '' );
		if ( 'Membership' !== $type || empty( $item['id'] ) ) {
			return null;
		}
		$order = is_array( $item['order'] ?? null ) ? $item['order'] : [];
		$payer = is_array( $item['payer'] ?? null ) ? $item['payer'] : [];
		$user  = is_array( $item['user'] ?? null ) ? $item['user'] : [];

		$fields = [];
		$email  = '';
		$phone  = '';
		$birth  = '';
		foreach ( (array) ( $item['customFields'] ?? [] ) as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$name   = self::text( $field['name'] ?? '' );
			$answer = self::text( $field['answer'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$fields[ $name ] = $answer;
			$kind            = (string) ( $field['type'] ?? '' );
			if ( '' === $email && preg_match( self::EMAIL_FIELD, $name ) && '' !== Text::email( $answer ) ) {
				$email = Text::email( $answer );
			} elseif ( '' === $phone && ( 'Phone' === $kind || preg_match( self::PHONE_FIELD, $name ) ) ) {
				$phone = $answer;
			} elseif ( '' === $birth && preg_match( self::BIRTH_FIELD, $name ) ) {
				$birth = self::birthDate( $answer );
			}
		}

		$first = Text::name( self::text( $user['firstName'] ?? $payer['firstName'] ?? '' ) );
		$last  = Text::name( self::text( $user['lastName'] ?? $payer['lastName'] ?? '' ) );

		$payerFirst = Text::name( self::text( $payer['firstName'] ?? '' ) );
		$payerLast  = Text::name( self::text( $payer['lastName'] ?? '' ) );
		$isPayer    = Text::fold( $first ) === Text::fold( $payerFirst ) && Text::fold( $last ) === Text::fold( $payerLast );

		$payerEmail = Text::email( (string) ( $payer['email'] ?? '' ) );
		if ( '' === $birth && $isPayer && ! empty( $payer['dateOfBirth'] ) ) {
			$birth = (string) Validity::calendarDate( (string) $payer['dateOfBirth'] );
		}

		$orderDate = Validity::parse( (string) ( $order['date'] ?? $item['meta']['createdAt'] ?? '' ), $tz )
			?? new \DateTimeImmutable( 'now', $tz );

		return [
			'item_id'       => (int) $item['id'],
			'order_id'      => (int) ( $order['id'] ?? 0 ),
			'form_slug'     => self::text( $order['formSlug'] ?? $rule['slug'] ?? '' ),
			'form_type'     => self::text( $order['formType'] ?? 'Membership' ),
			'tier_name'     => self::text( $item['name'] ?? '' ),
			'tier_id'       => (int) ( $item['tierId'] ?? 0 ),
			'amount'        => (int) ( $item['amount'] ?? 0 ),
			'state'         => self::text( $item['state'] ?? 'Unknown' ),
			'order_date'    => $orderDate->format( 'Y-m-d H:i:s' ),
			'valid_from'    => $orderDate->format( 'Y-m-d' ),
			'valid_until'   => Validity::until( $rule, $orderDate ),
			'first_name'    => $first,
			'last_name'     => $last,
			'email'         => '' !== $email ? $email : $payerEmail,
			'payer_email'   => $payerEmail,
			'payer_name'    => trim( $payerFirst . ' ' . $payerLast ),
			'phone'         => $phone,
			'birth_date'    => $birth,
			'address'       => $isPayer ? self::text( $payer['address'] ?? '' ) : '',
			'zip_code'      => $isPayer ? self::text( $payer['zipCode'] ?? '' ) : '',
			'city'          => $isPayer ? self::text( $payer['city'] ?? '' ) : '',
			'country'       => $isPayer ? self::text( $payer['country'] ?? '' ) : '',
			'custom_fields' => $fields,
			'card_url'      => self::safeUrl( (string) ( $item['membershipCardUrl'] ?? '' ) ),
		];
	}

	/**
	 * Clé qui identifie une personne d'une année sur l'autre : prénom + nom + e-mail,
	 * sans accents ni majuscules. Deux enfants inscrits par le même parent restent
	 * deux adhérents ; la même personne qui ré-adhère retrouve sa fiche.
	 */
	public static function memberKey( string $firstName, string $lastName, string $email ): string {
		return sha1( Text::fold( $firstName ) . '|' . Text::fold( $lastName ) . '|' . strtolower( trim( $email ) ) );
	}

	/** Réponse « date » d'un champ complémentaire : 15/03/1980, 1980-03-15 ou ISO complet. */
	private static function birthDate( string $answer ): string {
		if ( preg_match( '~^(\d{1,2})/(\d{1,2})/(\d{4})$~', $answer, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
			return sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
		}
		return (string) Validity::calendarDate( $answer );
	}

	/** Seules les adresses https de HelloAsso sont gardées (lien de carte d'adhérent). */
	private static function safeUrl( string $url ): string {
		return preg_match( '~^https://([a-z0-9-]+\.)*helloasso(-sandbox)?\.com/~i', $url ) ? $url : '';
	}

	/** Texte reçu de HelloAsso, nettoyé avant d'être enregistré (balises, octets de contrôle, espaces). */
	private static function text( $value ): string {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}
}
