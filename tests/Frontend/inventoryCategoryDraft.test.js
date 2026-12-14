import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import {
    NAME_MAX_LENGTH,
    buildValueCountMap,
    computeImpact,
    draftFingerprint,
    draftPayload,
    draftProblems,
    emptyDraft,
    newDraftProperty,
    promoteProperty,
    promotionCandidates,
    toDraft,
} from '../../resources/js/Pages/InventorySetting/Components/Categories/categoryDraft.js';

const property = (id, type = 'text', pivot = {}) => ({id, name: `P${id}`, type, pivot: {value: '', position: 0, is_required: 0, ...pivot}});

const serverCategory = () => ({
    id: 10,
    name: 'Bühne',
    show_in_shop: 1,
    articles_count: 12,
    properties: [
        property(2, 'text', {position: 1}),
        property(1, 'checkbox', {position: 0, value: '1', is_required: 1}),
    ],
    subcategories: [
        {id: 20, name: 'Hebezeuge', articles_count: 5, properties: [property(3, 'room', {value: '7'})]},
        {id: 21, name: 'Traversen', articles_count: 4, properties: [property(3), property(4)]},
    ],
});

const catalog = new Map([1, 2, 3, 4, 5].map((id) => [id, {id, name: `P${id}`, is_required: false}]));

test('Entwurf übernimmt Reihenfolge, Standardwerte und Pflicht aus der Zuordnung', () => {
    const draft = toDraft(serverCategory());

    assert.deepEqual(draft.properties, [
        {id: 1, defaultValue: true, isRequired: true},
        {id: 2, defaultValue: '', isRequired: false},
    ]);
    assert.equal(draft.show_in_shop, true);
    assert.equal(draft.subcategories[0].properties[0].defaultValue, 7, 'Raum-Standard als Zahl');
    assert.notEqual(draft.subcategories[0].uid, draft.subcategories[1].uid);
});

test('Request-Daten: Werte als Text, Namen ohne Rand-Leerzeichen, neue Unterkategorie mit id null', () => {
    const draft = toDraft(serverCategory());
    draft.name = '  Bühne  ';
    draft.subcategories.push({uid: 'x', id: undefined, name: ' Neu ', properties: [{id: 5, defaultValue: null, isRequired: 1}]});

    const payload = draftPayload(draft);

    assert.equal(payload.name, 'Bühne');
    assert.deepEqual(payload.properties[0], {id: 1, defaultValue: 'true', isRequired: true});
    assert.deepEqual(payload.subcategories[0].properties[0], {id: 3, defaultValue: '7', isRequired: false});
    assert.deepEqual(payload.subcategories[2], {id: null, name: 'Neu', properties: [{id: 5, defaultValue: '', isRequired: true}]});
    assert.equal('uid' in payload.subcategories[0], false);
});

test('Fingerabdruck erkennt echte Änderungen und ignoriert die Unterkategorie-Schlüssel', () => {
    const first = toDraft(serverCategory());
    const second = toDraft(serverCategory());
    assert.equal(draftFingerprint(first), draftFingerprint(second));

    second.properties.reverse();
    assert.notEqual(draftFingerprint(first), draftFingerprint(second), 'Reihenfolge zählt');

    const third = toDraft(serverCategory());
    third.properties[1].isRequired = true;
    assert.notEqual(draftFingerprint(first), draftFingerprint(third));
});

test('Probleme: leerer Name, leere und doppelte Unterkategorie, zu langer Name', () => {
    assert.deepEqual(draftProblems(emptyDraft()), ['name']);

    const draft = toDraft(serverCategory());
    assert.deepEqual(draftProblems(draft), []);

    draft.subcategories[0].name = '  ';
    assert.deepEqual(draftProblems(draft), ['sub-name']);

    draft.subcategories[0].name = ' traversen ';
    assert.deepEqual(draftProblems(draft), ['sub-duplicate']);

    draft.subcategories[0].name = 'x'.repeat(NAME_MAX_LENGTH + 1);
    assert.deepEqual(draftProblems(draft), ['name-length']);

    draft.subcategories[0].name = 'x'.repeat(NAME_MAX_LENGTH);
    assert.deepEqual(draftProblems(draft), []);
});

test('Hochstufen: nur Eigenschaften, die in jeder Unterkategorie stehen', () => {
    const draft = toDraft(serverCategory());
    assert.deepEqual(promotionCandidates(draft), [3]);

    draft.subcategories.pop();
    assert.deepEqual(promotionCandidates(draft), [], 'eine Unterkategorie reicht nicht');
});

test('Hochstufen verschiebt die Eigenschaft und nimmt die Einstellungen der ersten Fundstelle', () => {
    const draft = toDraft(serverCategory());
    promoteProperty(draft, 3);

    assert.deepEqual(draft.properties.at(-1), {id: 3, defaultValue: 7, isRequired: false});
    assert.deepEqual(draft.subcategories.map((sub) => sub.properties.map((p) => p.id)), [[], [4]]);

    promoteProperty(draft, 3);
    assert.equal(draft.properties.filter((p) => p.id === 3).length, 1, 'kein zweites Mal');
});

test('Neue Zuordnung startet leer, Checkbox mit „nein“', () => {
    assert.deepEqual(newDraftProperty({id: 9, type: 'checkbox'}), {id: 9, defaultValue: false, isRequired: false});
    assert.deepEqual(newDraftProperty({id: 9, type: 'text'}), {id: 9, defaultValue: '', isRequired: false});
});

test('Folgen: unveränderter Entwurf und neue Kategorie haben keine', () => {
    const original = serverCategory();
    assert.deepEqual(computeImpact(original, toDraft(original), new Map(), catalog).items, []);

    const fresh = emptyDraft();
    fresh.properties.push({id: 5, defaultValue: 'x', isRequired: true});
    assert.deepEqual(computeImpact(null, fresh, new Map(), catalog), {items: [], removedWithValues: 0, canApplyDefaults: false});
});

test('Folgen: neue Kategorie-Eigenschaft betrifft alle Artikel, mit Standardwert ist das Eintragen möglich', () => {
    const original = serverCategory();
    const draft = toDraft(original);
    draft.properties.push({id: 5, defaultValue: 'neu', isRequired: false});

    const impact = computeImpact(original, draft, new Map(), catalog);

    assert.deepEqual(impact.items, [{kind: 'added', property: 'P5', scope: 'Bühne', articles: 12}]);
    assert.equal(impact.canApplyDefaults, true);
});

test('Folgen: hochgezogene Eigenschaft zählt nur Artikel, die das Feld noch nicht hatten', () => {
    const original = serverCategory();
    const draft = toDraft(original);
    promoteProperty(draft, 3);

    const impact = computeImpact(original, draft, new Map(), catalog);

    // 12 Artikel, 5 + 4 hatten das Feld schon über ihre Unterkategorie
    assert.deepEqual(impact.items, [{kind: 'moved-up', property: 'P3', scope: 'Bühne', articles: 3}]);
    assert.equal(impact.removedWithValues, 0);
});

test('Folgen: gestrichene Eigenschaft nennt die Artikel mit Wert', () => {
    const original = serverCategory();
    const draft = toDraft(original);
    draft.properties = draft.properties.filter((p) => p.id !== 2);
    const counts = buildValueCountMap([
        {category_id: 10, sub_category_id: null, property_id: 2, articles: 2},
        {category_id: 10, sub_category_id: 20, property_id: 2, articles: '3'},
        {category_id: 99, sub_category_id: null, property_id: 2, articles: 50},
    ]);

    const impact = computeImpact(original, draft, counts, catalog);

    assert.deepEqual(impact.items, [{kind: 'removed', property: 'P2', scope: 'Bühne', articles: 12, withValue: 5}]);
    assert.equal(impact.removedWithValues, 5);
});

test('Folgen: in eine Unterkategorie verschoben bleibt dort erhalten', () => {
    const original = serverCategory();
    const draft = toDraft(original);
    const moved = draft.properties.find((p) => p.id === 2);
    draft.properties = draft.properties.filter((p) => p.id !== 2);
    draft.subcategories[0].properties.push(moved);
    const counts = buildValueCountMap([
        {category_id: 10, sub_category_id: 20, property_id: 2, articles: 4},
        {category_id: 10, sub_category_id: 21, property_id: 2, articles: 1},
    ]);

    const impact = computeImpact(original, draft, counts, catalog);

    // 12 Artikel, 5 behalten das Feld über „Hebezeuge“; nur der Wert in „Traversen“ ginge verloren
    assert.deepEqual(impact.items, [{kind: 'moved-down', property: 'P2', scope: 'Bühne', articles: 7, withValue: 1}]);
});

test('Folgen: gelöschte Unterkategorie und Änderungen in einer Unterkategorie', () => {
    const original = serverCategory();
    const draft = toDraft(original);
    draft.subcategories = draft.subcategories.filter((sub) => sub.id !== 21);
    draft.subcategories[0].properties = [{id: 5, defaultValue: '', isRequired: false}];
    const counts = buildValueCountMap([
        {category_id: 10, sub_category_id: 21, property_id: 4, articles: 2},
        {category_id: 10, sub_category_id: 21, property_id: 3, articles: 3},
        {category_id: 10, sub_category_id: 20, property_id: 3, articles: 5},
    ]);

    const impact = computeImpact(original, draft, counts, catalog);

    assert.deepEqual(impact.items, [
        {kind: 'added', property: 'P5', scope: 'Hebezeuge', articles: 5},
        {kind: 'removed', property: 'P3', scope: 'Hebezeuge', articles: 5, withValue: 5},
        {kind: 'sub-deleted', scope: 'Traversen', articles: 4, properties: 2, withValue: 3},
    ]);
    assert.equal(impact.removedWithValues, 8);
    assert.equal(impact.canApplyDefaults, false, 'ohne Standardwert gibt es nichts einzutragen');
});

test('Folgen: hochgeladene Dateien bleiben am Artikel und zählen nicht zu den löschbaren Werten', () => {
    const original = serverCategory();
    const draft = toDraft(original);
    draft.properties = draft.properties.filter((p) => p.id !== 2);
    draft.subcategories = draft.subcategories.filter((sub) => sub.id !== 21);
    draft.subcategories[0].properties = [];
    const files = new Map(catalog);
    for (const id of [2, 3]) {
        files.set(id, {...catalog.get(id), type: 'file'});
    }
    const counts = buildValueCountMap([
        {category_id: 10, sub_category_id: null, property_id: 2, articles: 6},
        {category_id: 10, sub_category_id: 20, property_id: 3, articles: 5},
        {category_id: 10, sub_category_id: 21, property_id: 3, articles: 4},
        {category_id: 10, sub_category_id: 21, property_id: 4, articles: 1},
    ]);

    const impact = computeImpact(original, draft, counts, files);

    assert.deepEqual(impact.items.map((item) => [item.kind, item.withValue]), [
        ['removed', 6],
        ['removed', 5],
        ['sub-deleted', 1],
    ]);
    assert.equal(impact.removedWithValues, 1, 'nur der Textwert aus der gelöschten Unterkategorie');
});

test('Folgen: neues Pflichtfeld nennt die Artikel ohne Wert, bestehende Pflicht bleibt still', () => {
    const original = serverCategory();
    const draft = toDraft(original);
    draft.properties.find((p) => p.id === 2).isRequired = true;
    draft.subcategories[1].properties.find((p) => p.id === 4).isRequired = true;
    const counts = buildValueCountMap([
        {category_id: 10, sub_category_id: null, property_id: 2, articles: 1},
        {category_id: 10, sub_category_id: 20, property_id: 2, articles: 4},
        {category_id: 10, sub_category_id: 21, property_id: 4, articles: 4},
    ]);

    const impact = computeImpact(original, draft, counts, catalog);

    // P1 war schon Pflicht, P4 ist bei allen 4 Artikeln gefüllt
    assert.deepEqual(impact.items, [{kind: 'required', property: 'P2', scope: 'Bühne', missing: 7}]);
});

test('Folgen: überall verpflichtende Eigenschaft löst keinen Pflicht-Hinweis aus', () => {
    const original = serverCategory();
    const draft = toDraft(original);
    draft.properties.find((p) => p.id === 2).isRequired = true;
    const strictCatalog = new Map(catalog);
    strictCatalog.set(2, {id: 2, name: 'P2', is_required: true});

    assert.deepEqual(computeImpact(original, draft, new Map(), strictCatalog).items, []);
});

test('Folgen: mit „Standardwerte eintragen“ zählt ein neues Pflichtfeld nur Artikel, die leer bleiben', () => {
    const original = serverCategory();
    const draft = toDraft(original);
    draft.properties.push({id: 5, defaultValue: 'abc', isRequired: true});
    draft.subcategories[0].properties.push({id: 4, defaultValue: 'x', isRequired: true});

    const without = computeImpact(original, draft, new Map(), catalog);
    assert.deepEqual(without.items.filter((item) => item.kind === 'required'), [
        {kind: 'required', property: 'P5', scope: 'Bühne', missing: 12},
        {kind: 'required', property: 'P4', scope: 'Hebezeuge', missing: 5},
    ]);

    const withDefaults = computeImpact(original, draft, new Map(), catalog, {applyDefaults: true});
    assert.deepEqual(withDefaults.items.filter((item) => item.kind === 'required'), []);
    assert.equal(withDefaults.canApplyDefaults, true);
});

test('Folgen: individuelle Werte (z. B. Seriennummern) bekommen nie einen Standardwert', () => {
    const original = serverCategory();
    const draft = toDraft(original);
    draft.properties.push({id: 5, defaultValue: 'abc', isRequired: true});
    const individual = new Map(catalog);
    individual.set(5, {id: 5, name: 'P5', is_required: false, individual_value: true});

    const impact = computeImpact(original, draft, new Map(), individual, {applyDefaults: true});

    assert.equal(impact.canApplyDefaults, false);
    assert.deepEqual(impact.items.at(-1), {kind: 'required', property: 'P5', scope: 'Bühne', missing: 12});
});

test('Folgen: hochgezogenes Pflichtfeld mit Standardwert füllt nur die Artikel, die das Feld neu bekommen', () => {
    const original = serverCategory();
    const draft = toDraft(original);
    promoteProperty(draft, 3);
    draft.properties.at(-1).isRequired = true;
    draft.properties.at(-1).defaultValue = 9;

    const impact = computeImpact(original, draft, new Map(), catalog, {applyDefaults: true});

    // 12 Artikel: 3 bekommen das Feld neu samt Standardwert, 9 hatten es schon (leer)
    assert.deepEqual(impact.items.at(-1), {kind: 'required', property: 'P3', scope: 'Bühne', missing: 9});
});

test('Entwurf lässt Eigenschaften weg, die im Altbestand in Kategorie und Unterkategorie zugleich stehen', () => {
    const category = serverCategory();
    category.subcategories[0].properties.push(property(2, 'text', {value: 'alt'}));

    const draft = toDraft(category);

    assert.deepEqual(draft.subcategories[0].properties.map((p) => p.id), [3]);
    assert.deepEqual(computeImpact(category, draft, new Map(), catalog).items, [], 'die Bereinigung ist keine Änderung für Artikel');
});

test('Hochstufen aus der Zeile einer Unterkategorie nimmt deren Einstellungen, nicht die der ersten', () => {
    const draft = toDraft(serverCategory());
    const [first, second] = draft.subcategories;
    second.properties.find((p) => p.id === 3).defaultValue = 'blau';
    second.properties.find((p) => p.id === 3).isRequired = true;

    promoteProperty(draft, 3, second);

    const moved = draft.properties.find((p) => p.id === 3);
    assert.equal(moved.defaultValue, 'blau');
    assert.equal(moved.isRequired, true);
    assert.equal(first.properties.some((p) => p.id === 3), false);
    assert.equal(second.properties.some((p) => p.id === 3), false);
});

test('Seite aus dem Browser-Verlauf: ein schon gesehenes Kennzeichen heißt neu laden', async () => {
    const {idFromSearch, seenBefore} = await import(
        '../../resources/js/Pages/InventorySetting/Components/Categories/pageFreshness.js'
    );

    assert.equal(seenBefore('antwort-1'), false);
    assert.equal(seenBefore('antwort-2'), false);
    assert.equal(seenBefore('antwort-1'), true, 'auch nach einer neueren Antwort');
    assert.equal(seenBefore(null), false);
    assert.equal(seenBefore(undefined), false);

    assert.equal(idFromSearch('?category=9&sub=4', 'category'), 9);
    assert.equal(idFromSearch('?category=9&sub=4', 'sub'), 4);
    assert.equal(idFromSearch('?category=9', 'sub'), null);
    assert.equal(idFromSearch('?category=abc', 'category'), null);
    assert.equal(idFromSearch('?category=-3', 'category'), null);
    assert.equal(idFromSearch('', 'category'), null);
});

test('Editor: Speichern nennt den Stand des Entwurfs und sendet nur angebotene Optionen', () => {
    const page = readFileSync(new URL('../../resources/js/Pages/InventorySetting/Categories.vue', import.meta.url), 'utf8');

    assert.match(page, /version: original\.value\.updated_at/);
    assert.match(page, /purge_removed_properties: purgeRemoved\.value && impact\.value\.removedWithValues > 0/);
    assert.match(page, /apply_defaults_to_existing: applyDefaults\.value && impact\.value\.canApplyDefaults/);
    assert.match(page, /:inert="processing"/);
});
