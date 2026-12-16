/**
 * These functions could be added to the js String properties
 * like shown in https://stackoverflow.com/a/3291856/9013718,
 * but I think @aggregate1166877 mentions an important factor to consider
 * which is that it could break other code.
 */


/**
 * For data retrieved with Ajax the html escape has to be done in the frontend.
 * https://stackoverflow.com/questions/6366849/html-escaping-the-data-returned-from-ajax-json
 *
 * Source: https://stackoverflow.com/questions/6234773/can-i-escape-html-special-chars-in-javascript
 *
 * @param {string|number} unsafeString
 * @return {string}
 */
export function html(unsafeString) {
    // Number has not the function replace() hence toString()
    return unsafeString?.toString()
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

/**
 * Remove special chars, the word "id" and adds uppercase to first letter
 * // e.g. user_role_id -> user role || User role
 *
 * @param {string} string
 * @param {boolean} upperCase
 * @return {string} string without special chars: -_ and first letter upper case if requested
 */
export function removeSpecialChars(string, upperCase = false) {
    let outputString = string?.toString()
        .replace(/_/g, ' ')
        .replace(/-/g, ' ')
        // Remove the word "id" as this function is currently mainly used to display form elements names to users
        .replace(/id/g, ' ') // e.g. user_role_id -> user role
        // Remove extra whitespace from both ends
        .trim();
    if (upperCase === true) {
        // Source: https://stackoverflow.com/a/3291856/9013718
        outputString = outputString.charAt(0).toUpperCase() + outputString.slice(1)
    }
    return outputString;
}

/**
 * Translate a string based on the translations added to the template with php gettext.
 * Translations are read from the <script type="application/json" id="...-translations"> elements
 * rendered by the templates (layout-translations, page-translations) via addTranslationsArray()
 * and stored in window.translations on the first call.
 * This function is to access the translation keys in js.
 * Example: __('Hello World') or __('Hello %s', 'World')
 * @param {string} key
 * @param args optional arguments to replace in translation string. %s and %d are supported.
 * @returns {string}
 */
export function __(key, ...args) {
    if (!window.translations) {
        loadTranslations();
    }
    let translation = window.translations && window.translations[key] ? window.translations[key] : key;

    if (args.length > 0) {
        args.forEach(arg => {
            translation = translation.replace(/%s|%d/, arg);
        });
    }
    return translation;
}

/**
 * Merge all JSON translation elements of the page into window.translations.
 */
function loadTranslations() {
    window.translations = {};
    document.querySelectorAll('script[type="application/json"][id$="-translations"]').forEach(element => {
        try {
            Object.assign(window.translations, JSON.parse(element.textContent));
        } catch (error) {
            console.error(`Could not parse translations of #${element.id}`, error);
        }
    });
}
