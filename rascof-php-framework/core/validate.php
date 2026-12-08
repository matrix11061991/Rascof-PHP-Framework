<?php
/**
 * Rascof — validation des données.
 *
 * $data = validate([
 *     'name'     => 'required|min:2|max:100',
 *     'email'    => 'required|email|unique:users,email',
 *     'password' => 'required|min:8|confirmed',
 *     'role'     => 'required|in:user,admin',
 * ], ['name' => 'Nom']);                     // libellés optionnels pour les messages
 *
 * En cas d'erreur : retour automatique au formulaire (erreurs + anciennes valeurs),
 * ou réponse JSON 422 pour une requête AJAX. Sinon retourne les champs validés.
 *
 * Règles : required nullable email url numeric int bool accepted date
 *          min:n max:n in:a,b same:champ confirmed regex:/…/
 *          unique:table,colonne[,idAIgnorer]  exists:table,colonne
 * (pour une regex contenant « | », passez les règles sous forme de tableau)
 */

function validate_label(string $field, array $labels): string
{
    return $labels[$field] ?? str_replace('_', ' ', $field);
}

/** Retourne ['champ' => 'message'] sans rien rediriger. */
function validate_errors(array $data, array $rules, array $labels = []): array
{
    $errors = [];

    foreach ($rules as $field => $ruleSet) {
        $list = is_array($ruleSet) ? $ruleSet : explode('|', $ruleSet);
        $raw = $data[$field] ?? null;
        $value = is_string($raw) ? trim($raw) : $raw;
        $label = validate_label($field, $labels);
        $empty = $value === null || $value === '' || $value === [];
        $numeric = in_array('numeric', $list, true) || in_array('int', $list, true);

        foreach ($list as $rule) {
            if ($rule === 'nullable') {
                continue;
            }
            [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);

            if ($name === 'required') {
                if ($empty) {
                    $errors[$field] = "Le champ « $label » est obligatoire.";
                    break;
                }
                continue;
            }
            if ($name === 'accepted') {
                if (!in_array($value, [1, '1', 'on', 'true', true, 'yes'], true)) {
                    $errors[$field] = "Vous devez accepter « $label ».";
                    break;
                }
                continue;
            }
            if ($empty) {
                continue; // règle facultative sur un champ vide : on ignore
            }

            $error = null;
            switch ($name) {
                case 'email':
                    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $error = "« $label » doit être une adresse e-mail valide.";
                    }
                    break;
                case 'url':
                    if (!filter_var($value, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', (string) $value)) {
                        $error = "« $label » doit être une URL valide (http ou https).";
                    }
                    break;
                case 'numeric':
                    if (!is_numeric($value)) {
                        $error = "« $label » doit être un nombre.";
                    }
                    break;
                case 'int':
                    if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                        $error = "« $label » doit être un nombre entier.";
                    }
                    break;
                case 'bool':
                    if (!in_array($value, [0, 1, '0', '1', 'on', 'off', 'true', 'false', true, false], true)) {
                        $error = "« $label » doit être vrai ou faux.";
                    }
                    break;
                case 'date':
                    if (!is_string($value) || strtotime($value) === false) {
                        $error = "« $label » doit être une date valide.";
                    }
                    break;
                case 'min':
                    if ($numeric) {
                        if (is_numeric($value) && $value < (float) $arg) {
                            $error = "« $label » doit être supérieur ou égal à $arg.";
                        }
                    } elseif (mb_strlen((string) $value) < (int) $arg) {
                        $error = "« $label » doit contenir au moins $arg caractères.";
                    }
                    break;
                case 'max':
                    if ($numeric) {
                        if (is_numeric($value) && $value > (float) $arg) {
                            $error = "« $label » doit être inférieur ou égal à $arg.";
                        }
                    } elseif (mb_strlen((string) $value) > (int) $arg) {
                        $error = "« $label » ne doit pas dépasser $arg caractères.";
                    }
                    break;
                case 'in':
                    if (!in_array((string) $value, explode(',', (string) $arg), true)) {
                        $error = "La valeur choisie pour « $label » n'est pas valide.";
                    }
                    break;
                case 'same':
                    if ((string) $value !== (string) ($data[$arg] ?? '')) {
                        $error = "« $label » doit être identique à « " . validate_label((string) $arg, $labels) . ' ».';
                    }
                    break;
                case 'confirmed':
                    if ((string) $value !== (string) ($data[$field . '_confirmation'] ?? '')) {
                        $error = "La confirmation de « $label » ne correspond pas.";
                    }
                    break;
                case 'regex':
                    if (@preg_match((string) $arg, (string) $value) !== 1) {
                        $error = "Le format de « $label » est invalide.";
                    }
                    break;
                case 'unique':
                    [$table, $column, $ignore] = array_pad(explode(',', (string) $arg), 3, null);
                    $column = $column ?: $field;
                    // LOWER() : même résultat sous MySQL et SQLite (« A@x.fr » = « a@x.fr »).
                    $sql = 'SELECT COUNT(*) FROM ' . db_ident($table) . ' WHERE LOWER(' . db_ident($column) . ') = LOWER(?)';
                    $params = [$value];
                    if ($ignore !== null && $ignore !== '') {
                        $sql .= ' AND id <> ?';
                        $params[] = $ignore;
                    }
                    if ((int) db_value($sql, $params) > 0) {
                        $error = "Cette valeur de « $label » est déjà utilisée.";
                    }
                    break;
                case 'exists':
                    [$table, $column] = array_pad(explode(',', (string) $arg), 2, null);
                    $column = $column ?: $field;
                    if ((int) db_value('SELECT COUNT(*) FROM ' . db_ident($table) . ' WHERE ' . db_ident($column) . ' = ?', [$value]) === 0) {
                        $error = "La valeur choisie pour « $label » n'existe pas.";
                    }
                    break;
                default:
                    throw new InvalidArgumentException("Règle de validation inconnue : $name");
            }

            if ($error !== null) {
                $errors[$field] = $error;
                break;
            }
        }
    }
    return $errors;
}

/** Valide la requête courante ; voir l'en-tête du fichier. */
function validate(array $rules, array $labels = [], ?array $data = null): array
{
    $data = $data ?? input();
    $errors = validate_errors($data, $rules, $labels);

    if ($errors) {
        if (wants_json()) {
            json_response(['errors' => $errors], 422);
        }
        $old = [];
        foreach ($data as $key => $value) {
            // On ne renvoie jamais les mots de passe ni les jetons dans le formulaire.
            if (!str_contains((string) $key, 'password') && $key[0] !== '_') {
                $old[$key] = $value;
            }
        }
        $_SESSION['_errors'] = $errors;
        $_SESSION['_old'] = $old;
        // Sans en-tête Referer, on retourne sur la même adresse (en GET) plutôt qu'à l'accueil.
        back(request_path());
    }

    $clean = [];
    foreach (array_keys($rules) as $field) {
        $value = $data[$field] ?? null;
        $clean[$field] = is_string($value) ? trim($value) : $value;
    }
    return $clean;
}

/* ----- Lecture des erreurs et anciennes valeurs (après redirection) ----- */

function validation_state(): array
{
    static $state = null;
    if ($state === null) {
        $state = ['errors' => $_SESSION['_errors'] ?? [], 'old' => $_SESSION['_old'] ?? []];
        unset($_SESSION['_errors'], $_SESSION['_old']);
    }
    return $state;
}

/** Ancienne valeur saisie (ou $default si le formulaire n'a pas été renvoyé). */
function old(string $key, $default = '')
{
    $old = validation_state()['old'];
    return array_key_exists($key, $old) ? $old[$key] : $default;
}

/** Vrai si on réaffiche un formulaire après une erreur de validation. */
function old_input_present(): bool
{
    return validation_state()['old'] !== [];
}

function field_error(string $key): ?string
{
    return validation_state()['errors'][$key] ?? null;
}

function all_errors(): array
{
    return validation_state()['errors'];
}
