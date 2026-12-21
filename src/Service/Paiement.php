<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Service;

/**
 * Paiement unique de MesVacances par Stripe Checkout (appels directs à l'API, sans bibliothèque).
 * La clé secrète vient de la variable STRIPE_SECRET_KEY du .env.local (sk_test_… en local, sk_live_… en ligne).
 */
final class Paiement
{
    /** Prix d'un voyage, en centimes d'euro, TTC. */
    public const PRIX_CENTIMES = 4900;

    public function estConfigure(): bool
    {
        return '' !== $this->cle();
    }

    /**
     * Crée la page de paiement Stripe et renvoie son adresse.
     *
     * @throws \RuntimeException si Stripe refuse ou n'est pas joignable
     */
    public function creerSession(string $urlSucces, string $urlAnnulation): string
    {
        $reponse = $this->appeler('POST', '/v1/checkout/sessions', [
            'mode' => 'payment',
            'locale' => 'fr',
            'allow_promotion_codes' => 'true',
            'success_url' => $urlSucces,
            'cancel_url' => $urlAnnulation,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => self::PRIX_CENTIMES,
                    'product_data' => [
                        'name' => 'MesVacances : un voyage et son livre souvenir',
                        'description' => 'Paiement unique, sans abonnement',
                    ],
                ],
            ]],
        ]);

        if (!is_string($reponse['url'] ?? null) || '' === $reponse['url']) {
            throw new \RuntimeException('Réponse Stripe sans adresse de paiement.');
        }

        return $reponse['url'];
    }

    /** Vrai si la session de paiement Stripe a bien été payée. */
    public function estPaye(string $idSession): bool
    {
        if (1 !== preg_match('/^cs_(test|live)_[A-Za-z0-9]+$/', $idSession)) {
            return false;
        }
        try {
            $reponse = $this->appeler('GET', '/v1/checkout/sessions/'.$idSession);
        } catch (\RuntimeException) {
            return false;
        }

        // « no_payment_required » : session terminée avec un code promo à 100 %.
        return 'complete' === ($reponse['status'] ?? null)
            && in_array($reponse['payment_status'] ?? null, ['paid', 'no_payment_required'], true);
    }

    private function cle(): string
    {
        return trim((string) ($_SERVER['STRIPE_SECRET_KEY'] ?? $_ENV['STRIPE_SECRET_KEY'] ?? ''));
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    private function appeler(string $methode, string $chemin, array $donnees = []): array
    {
        if (!$this->estConfigure()) {
            throw new \RuntimeException('STRIPE_SECRET_KEY manque dans le .env.local.');
        }
        $ch = curl_init('https://api.stripe.com'.$chemin);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$this->cle()],
        ];
        if ('POST' === $methode) {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = http_build_query($donnees);
        }
        curl_setopt_array($ch, $options);
        $corps = curl_exec($ch);
        $erreur = curl_error($ch);
        curl_close($ch);

        if (false === $corps) {
            throw new \RuntimeException('Stripe injoignable : '.$erreur);
        }
        $json = json_decode((string) $corps, true);
        if (!is_array($json)) {
            throw new \RuntimeException('Réponse Stripe illisible.');
        }
        if (isset($json['error'])) {
            throw new \RuntimeException('Stripe : '.(string) ($json['error']['message'] ?? 'erreur'));
        }

        return $json;
    }
}
