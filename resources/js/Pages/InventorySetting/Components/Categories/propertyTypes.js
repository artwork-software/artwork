/**
 * Icon und Übersetzungsschlüssel je Eigenschaftstyp. Die Schlüssel entsprechen den Typnamen aus dem
 * Eigenschaften-Modal (dort capitalizeFirstLetter(type)), damit überall derselbe Text steht.
 */
const TYPES = {
    text: {icon: 'IconLetterCase', label: 'Text'},
    number: {icon: 'IconHash', label: 'Number'},
    date: {icon: 'IconCalendar', label: 'Date'},
    year: {icon: 'IconCalendarEvent', label: 'Year'},
    time: {icon: 'IconClock', label: 'Time'},
    'datetime-local': {icon: 'IconCalendarTime', label: 'Datetime'},
    checkbox: {icon: 'IconSquareCheck', label: 'Checkbox'},
    selection: {icon: 'IconList', label: 'Selection'},
    file: {icon: 'IconPaperclip', label: 'File'},
    room: {icon: 'IconDoor', label: 'Room'},
    manufacturer: {icon: 'IconBuildingFactory2', label: 'Manufacturer'},
}

const FALLBACK = {icon: 'IconTag', label: 'Text'}

export const propertyTypeIcon = (type) => (TYPES[type] ?? FALLBACK).icon

export const propertyTypeLabel = (type) => TYPES[type]?.label
    ?? (String(type ?? '').charAt(0).toUpperCase() + String(type ?? '').slice(1))
