import test from 'node:test'
import assert from 'node:assert/strict'
import {
    bulkSpecialDayChanges,
    countByType,
    countriesOf,
    defaultCountry,
    defaultYear,
    filterHolidays,
    formatDate,
    formatDateRange,
    holidayTypeMeta,
    holidayYears,
    importBlockedReason,
    isFiltered,
    regionNames,
    specialDayValue,
    subdivisionLabel,
    subdivisionsOfCountry,
    validateHolidayForm,
} from '../../resources/js/Pages/Settings/Holidays/holidaySettings.js'

const hamburg = {id: 1, name: 'Hamburg', code: 'HH', country_code: 'DE'}
const berlin = {id: 2, name: 'Berlin', code: 'BE', country_code: 'DE'}
const bern = {id: 3, name: 'Bern', code: 'BE', country_code: 'CH'}

const holidays = [
    {id: 1, name: 'Neujahr', date: '2026-01-01', end_date: '2026-01-01', type: 'public', yearly: false, treatAsSpecialDay: true, subdivisions: []},
    {id: 2, name: 'Sommerferien', date: '2026-07-06', end_date: '2026-08-14', type: 'school', yearly: false, treatAsSpecialDay: false, subdivisions: [hamburg]},
    {id: 3, name: 'Weihnachtsferien', date: '2026-12-21', end_date: '2027-01-02', type: 'school', yearly: false, treatAsSpecialDay: false, subdivisions: [berlin]},
    {id: 4, name: 'Hausfeiertag', date: '2020-05-05', end_date: '2020-05-05', type: 'custom', yearly: true, treatAsSpecialDay: false, subdivisions: []},
    {id: 5, name: 'Berchtoldstag', date: '2027-01-02', end_date: '2027-01-02', type: 'public', yearly: false, treatAsSpecialDay: true, subdivisions: [bern]},
]

test('dates are shown as DD.MM.YYYY', () => {
    assert.equal(formatDate('2026-12-24'), '24.12.2026')
    assert.equal(formatDate('2026-12-24T00:00:00.000000Z'), '24.12.2026')
    assert.equal(formatDate(null), '')
    assert.equal(formatDate('24.12.2026'), '')
})

test('a single day shows one date, a period shows both', () => {
    assert.equal(formatDateRange(holidays[0]), '01.01.2026')
    assert.equal(formatDateRange(holidays[1], 'bis'), '06.07.2026 bis 14.08.2026')
    assert.equal(formatDateRange({date: '2026-03-01', end_date: null}), '01.03.2026')
})

test('years come from the entries, yearly entries do not add a year', () => {
    assert.deepEqual(holidayYears(holidays), [2026, 2027])
    assert.equal(defaultYear(holidays, 2026), 2026)
    assert.equal(defaultYear(holidays, 2031), 'all')
    assert.equal(defaultYear([], 2026), 'all')
})

test('the year filter keeps periods across the turn of the year and yearly entries', () => {
    const names = (year) => filterHolidays(holidays, {year}).map((holiday) => holiday.name)

    assert.deepEqual(names(2026), ['Neujahr', 'Sommerferien', 'Weihnachtsferien', 'Hausfeiertag'])
    assert.deepEqual(names(2027), ['Weihnachtsferien', 'Hausfeiertag', 'Berchtoldstag'])
    assert.equal(names('all').length, holidays.length)
})

test('the type filter and the search narrow the list', () => {
    assert.deepEqual(filterHolidays(holidays, {type: 'school'}).map((holiday) => holiday.id), [2, 3])
    assert.deepEqual(filterHolidays(holidays, {query: '  ferien '}).map((holiday) => holiday.id), [2, 3])
    // Suche findet auch über den Namen der Region
    assert.deepEqual(filterHolidays(holidays, {query: 'hamburg'}).map((holiday) => holiday.id), [2])
    assert.deepEqual(filterHolidays(holidays, {query: 'gibt es nicht'}), [])
})

test('the region filter keeps entries without region because they apply everywhere', () => {
    assert.deepEqual(filterHolidays(holidays, {subdivisionId: 1}).map((holiday) => holiday.id), [1, 2, 4])
    assert.deepEqual(filterHolidays(holidays, {subdivisionId: '3'}).map((holiday) => holiday.id), [1, 4, 5])
})

test('filters combine and report whether one is active', () => {
    const filters = {query: 'ferien', year: 2027, type: 'school', subdivisionId: 2}

    assert.deepEqual(filterHolidays(holidays, filters).map((holiday) => holiday.id), [3])
    assert.equal(isFiltered(filters), true)
    assert.equal(isFiltered({query: ' ', year: 'all', type: 'all', subdivisionId: 'all'}), false)
    assert.equal(isFiltered({}), false)
})

test('type counts follow the other filters but not the type filter', () => {
    assert.deepEqual(countByType(holidays, {year: 2026, type: 'school'}), {all: 4, public: 1, school: 2, custom: 1})
})

test('countries come from the loaded regions instead of a fixed list', () => {
    assert.deepEqual(countriesOf([hamburg, berlin, bern]), [
        {code: 'CH', name: 'Switzerland'},
        {code: 'DE', name: 'Germany'},
    ])
    assert.deepEqual(countriesOf([{id: 9, name: 'Wien', code: '9', country_code: 'XX'}]), [{code: 'XX', name: 'XX'}])
    assert.deepEqual(countriesOf([]), [])
})

test('the import starts with the country of the saved regions, then the instance country', () => {
    const subdivisions = [hamburg, berlin, bern]

    assert.equal(defaultCountry(subdivisions, [3], 'DE'), 'CH')
    assert.equal(defaultCountry(subdivisions, [], 'ch'), 'CH')
    assert.equal(defaultCountry(subdivisions, [], 'AT'), 'CH')
    assert.equal(defaultCountry([], [], 'DE'), null)
    assert.deepEqual(subdivisionsOfCountry(subdivisions, 'DE').map((subdivision) => subdivision.id), [1, 2])
})

test('regions with the same code are told apart by their country', () => {
    assert.equal(subdivisionLabel(bern, true), 'Bern (CH)')
    assert.equal(subdivisionLabel(berlin, false), 'Berlin')
    assert.equal(regionNames({subdivisions: [hamburg, berlin]}), 'Hamburg, Berlin')
    assert.equal(regionNames({}), '')
})

test('the import names the reason while it cannot be checked', () => {
    assert.equal(
        importBlockedReason({selectedSubdivisions: [], publicHolidays: true, schoolHolidays: false}),
        'Select at least one region.'
    )
    assert.equal(
        importBlockedReason({selectedSubdivisions: [hamburg], publicHolidays: false, schoolHolidays: false}),
        'Select public holidays, school vacations or both.'
    )
    assert.equal(importBlockedReason({selectedSubdivisions: [hamburg], publicHolidays: false, schoolHolidays: true}), null)
})

test('the holiday form reports missing fields and a reversed period', () => {
    assert.deepEqual(validateHolidayForm({name: ' ', date: '', end_date: ''}), {
        name: 'Please enter a name.',
        date: 'Please select a date',
    })
    assert.deepEqual(validateHolidayForm({name: 'Ferien', date: '2026-07-10', end_date: '2026-07-01'}), {
        end_date: 'The end date must not be before the start date.',
    })
    assert.deepEqual(validateHolidayForm({name: 'Ferien', date: '2026-07-10', end_date: '2026-07-10'}), {})
    assert.deepEqual(validateHolidayForm({name: 'Ferien', date: '2026-07-10', end_date: null}), {})
})

test('a toggled special day tick wins over the loaded value until the list reloads', () => {
    assert.equal(specialDayValue(holidays[0]), true)
    assert.equal(specialDayValue(holidays[0], {1: false}), false)
    assert.equal(specialDayValue(holidays[1], {1: false}), false)
})

test('a bulk action only sends entries whose tick changes', () => {
    assert.deepEqual(bulkSpecialDayChanges(holidays.slice(0, 3), true), {2: true, 3: true})
    assert.deepEqual(bulkSpecialDayChanges(holidays.slice(0, 3), true, {2: true}), {3: true})
    assert.deepEqual(bulkSpecialDayChanges(holidays.slice(0, 3), false), {1: false})
})

test('unknown types fall back to the custom entry', () => {
    assert.equal(holidayTypeMeta('public').label, 'Statutory public holiday')
    assert.equal(holidayTypeMeta('bogus').label, 'Custom entry')
})
