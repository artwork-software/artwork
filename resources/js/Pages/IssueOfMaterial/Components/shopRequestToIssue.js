/**
 * Baut aus einer Shop-Anfrage die Vorbelegung einer neuen externen Materialausgabe.
 *
 * @param {object} request Anfrage aus inventory.shop-requests.index
 * @param {string} label übersetztes Wort für "Shop-Anfrage" im Namen der Ausgabe
 */
export function shopRequestToIssue(request, label) {
    const recipient = request.organization || request.name

    return {
        shop_request_id: request.id,
        // ohne E-Mail-Adresse (Anfrage vor Ort) lässt sich keine Zusage verschicken
        shop_request_has_email: Boolean(request.email),
        name: `${label}: ${recipient}`,
        material_value: 0,
        issue_date: request.start_date ?? '',
        return_date: request.end_date ?? '',
        return_remarks: '',
        external_name: request.organization ? `${request.organization} (${request.name})` : request.name,
        external_address: '',
        external_email: request.email ?? '',
        external_phone: request.phone ?? '',
        files: [],
        special_items: [],
        // Artikel im Papierkorb lassen sich nicht neu ausgeben
        articles: (request.items ?? [])
            .filter((item) => !item.is_trashed)
            .map((item) => ({
                ...item.article,
                // im Shop gescannte Einzelstücke wandern an die Position
                pieces: item.pieces ?? [],
                pivot: {
                    quantity: item.quantity,
                    unit_price: item.unit_price ?? item.article.pricing?.effective ?? null,
                },
            })),
    }
}
