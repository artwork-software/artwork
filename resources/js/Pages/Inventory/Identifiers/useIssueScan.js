import axios from 'axios'
import { failedRequestMessage, showAppToast } from '@/Helper/appToast'
import { useTranslation } from '@/Composeables/Translation.js'

/**
 * Scan in einer Materialausgabe: lädt den gescannten Artikel in Listenform und übergibt ihn an
 * dieselbe Funktion wie ein Klick in der Artikelsuche (neu hinzufügen oder Menge erhöhen).
 * rejectionFor(article) liefert einen Meldungstext, wenn der Artikel hier nicht hinzugefügt werden darf.
 */
export function useIssueScan(addArticleToIssue, rejectionFor = () => null) {
    const $t = useTranslation()

    const addScannedArticle = async (resolved) => {
        try {
            const { data } = await axios.get(route('inventory.articles.detail', resolved.article.id))
            const rejection = rejectionFor(data)
            if (rejection) {
                showAppToast('error', $t(rejection))
                return
            }
            // der Code hängt an einem bestimmten Stück: es wird an der Position festgehalten
            const added = addArticleToIssue(data, resolved.detailed_article ?? null)
            if (added === false) {
                showAppToast('info', $t('This piece is already part of the issue.'))
                return
            }
            showAppToast('success', $t('Added: {name}', { name: data.name }))
        } catch (error) {
            showAppToast('error', failedRequestMessage(error, 'The article could not be added.'))
        }
    }

    return { addScannedArticle }
}
