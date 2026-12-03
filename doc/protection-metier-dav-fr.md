# Protection des données métier avec CalDAV et CardDAV

CDav 6.3.1 conserve Dolibarr comme source des données métier. Les écritures
utilisent les classes natives et leurs transactions et triggers.

## Rendez-vous

Dans **Configuration du module CDav → Protection des données métier**, l’option
**Protéger les rendez-vous Dolibarr** est activée par défaut
(`CDAV_PROTECT_NATIVE_EVENTS=1`). Elle concerne les événements Agenda créés dans
Dolibarr, les rendez-vous issus de la réservation publique et les anciens
événements dont l’origine n’est pas certaine.

Depuis Outlook ou un autre client CalDAV, le propriétaire, ou un utilisateur
autorisé à modifier tous les événements, peut changer le titre, le lieu, les
notes libres et la priorité du rendez-vous. Pour un rendez-vous individuel,
il peut aussi changer l’heure de début, l’heure de fin et le réglage **Journée
entière**. Un changement de lieu porte sur l’adresse de cette visite. Lorsque
le lieu est vide, l’agenda peut afficher l’adresse du tiers à titre indicatif.
Les coordonnées du tiers se modifient sur sa fiche Dolibarr.

Depuis la version 6.5.3, si le client renvoie seulement le nouveau titre et
les dates, le lieu, les notes et la priorité conservent leur valeur dans Dolibarr.
Pour effacer le lieu ou les notes, le client doit transmettre le champ vide.
Une priorité iCalendar de `0` retire la priorité. Les sections générées à partir
du projet, de la tâche ou du tiers sont reconstruites à la lecture.

Le réglage **Libre/Occupé** porte sur l’affectation au calendrier concerné.
Dans le corps du rendez-vous, modifier les notes de la visite en laissant les
sections tâche, client, projet et documents telles qu’affichées. Les participants,
les liens métier et les règles de récurrence se gèrent dans Dolibarr. Si une
modification touche aussi une de ces données protégées, le serveur refuse
l’enregistrement entier. Le rendez-vous conserve son UID.

Un client peut renvoyer un rendez-vous provisoire sans renseigner son état
ni son lien vers la fiche. CDav conserve alors l’état et le lien. Une ligne
vide ajoutée par l’éditeur à la fin du bloc projet ou contact conserve les
notes et leur mise en forme dans Dolibarr.

### Tâches de l’Agenda dans Outlook

Pour une action Agenda affichée comme tâche dans Outlook, le propriétaire ou
le collaborateur disposant du droit de modifier tous les événements peut
changer le titre, les notes libres, la priorité et l’échéance. Il peut aussi
marquer la tâche comme terminée ou la rouvrir et régler son avancement. Ces
changements portent sur l’action Agenda. La tâche de projet liée conserve son
propre avancement.

Quand Outlook renvoie une tâche déjà terminée avec les mêmes jours de début
et de fin, CDav conserve les heures enregistrées dans Dolibarr. Un tel renvoi
conserve aussi la révision du rendez-vous si les autres champs sont inchangés.

### Tâches du module Projets

Une tâche de projet peut aussi être publiée directement dans le calendrier,
comme tâche ou comme événement selon la configuration du module. La renommer
depuis un client qui omet l’avancement, la priorité ou l’échéance conserve ces
valeurs dans le projet. Une tâche sans échéance peut ainsi rester ouverte sans
qu’une date de fin lui soit ajoutée à chaque synchronisation.

### Invitations et rappels

Depuis 6.3.1, une invitation permet aussi au participant authentifié de répondre
sans modifier les autres données métier. Son refus n'annule pas le rendez-vous
des autres. L'organisateur peut annuler explicitement son invitation ; les
déplacements et les délégations suivent les droits Agenda natifs. Les détails
et le cas des invitations extérieures sont décrits dans le
[guide Outlook et DAVx⁵](invitations-outlook-davx5-fr.md).

Les rappels natifs relatifs encore en attente suivent le déplacement, sans
changer leur destinataire, leur canal ou leur état et sans créer de nouvel
envoi. La révision de planification est avancée par le serveur. Les notifications
de déplacement ou d’annulation sont traitées après validation de la transaction.
Les écritures des rendez-vous et des contacts verrouillent également l’objet
natif pour conserver une liaison changée simultanément dans Dolibarr ou dans
un autre calendrier.

Un rappel créé dans Dolibarr et renvoyé à l’identique par CalDAV conserve son
identifiant et sa provenance. Il n’est pas recréé, y compris lorsque la protection
générale des rendez-vous est désactivée. Les rappels déjà traités ne sont pas
réarmés par la synchronisation.

Quand les rappels navigateur Dolibarr et leur synchronisation CDav sont activés,
un collaborateur peut ajouter, modifier et retirer ses propres rappels CalDAV
de type `DISPLAY` relatifs au début du rendez-vous. Les rappels créés dans
Dolibarr se gèrent dans Dolibarr.

La suppression reste soumise aux droits Agenda natifs. Pour un événement affecté
à plusieurs collaborateurs, elle retire uniquement l’affectation au calendrier
concerné. Pour une invitation, la suppression par l'organisateur annule le
rendez-vous pour tous, selon ses droits ; le retrait par un invité reste
personnel. Le retrait de la dernière affectation supprime le rendez-vous par
`ActionComm::delete()`. Le tiers, le projet et les contacts liés restent des
objets indépendants. Déplacer un rendez-vous entre deux calendriers change ses
affectations : cette opération se gère dans Dolibarr pour un événement protégé.

Les nouveaux événements créés depuis CalDAV restent modifiables depuis CalDAV.
Leur origine est enregistrée uniquement lors de leur création ; une lecture ou
une mise à jour d’un événement existant ne peut pas lui attribuer cette origine.
Sur tous les événements existants, les participants renvoyés par CalDAV ne
peuvent pas remplacer le tiers ou les contacts natifs.

Désactiver l’option autorise les modifications CalDAV habituelles des événements
Dolibarr. La conservation de leurs liaisons tiers et contacts reste obligatoire.

### Journal des suppressions

Depuis la version 6.5.6, réactiver le module après la mise à jour installe le
journal et sa tâche planifiée de nettoyage. Le journal couvre les suppressions
effectuées par l’API native `ActionComm::delete()` avec ses triggers actifs
(interface, API, clients CalDAV) et les retraits d’affectation par CalDAV.
Dans phpMyAdmin, sélectionner la base du CRM et adapter le préfixe `llx_` au besoin.

```sql
SELECT datec, entity, action_id, actor_id, calendar_id, source,
       http_method, client_agent, entrypoint, outcome, reason
FROM llx_cdav_delete_audit
WHERE datec >= NOW() - INTERVAL 7 DAY
ORDER BY datec DESC, rowid DESC;
```

`action_id` désigne la fiche Agenda et `actor_id` le compte qui a exécuté
l’opération. `client_agent` reprend le logiciel déclaré dans la requête.
Un compte partagé ou une synchronisation automatique nécessitent de recouper
l’heure et l’identifiant avec les journaux d’accès et le rapport du client.

| Résultat ou motif | Interprétation |
| --- | --- |
| `delete` | La transaction a supprimé la fiche native. |
| `detach` | Le calendrier a perdu son affectation. La fiche a été conservée. |
| `last_assignment` | Le calendrier supprimé détenait la dernière affectation. |
| `shared_detach` | Un autre calendrier conserve le rendez-vous. |
| `organizer_cancel` | Suppression d’une invitation depuis le calendrier de l’organisateur. |
| `series_cleanup` | Une mise à jour CalDAV a regroupé des occurrences d’une ancienne série. |
| `native_delete` | Un appel à la suppression native est intervenu hors de ces chemins CalDAV. |

La tâche quotidienne et chaque nouvelle écriture purgent les entrées vieilles de
plus de sept jours pour l’entité concernée. Une transaction annulée annule
aussi son entrée. Les SQL directs, les appels qui désactivent les triggers et les
opérations antérieures à l’installation échappent au journal. La table
`cdav_sync_change` indique quand une synchronisation a constaté une disparition.

### Restaurer un rendez-vous métier

Quand CalDAV efface une fiche créée dans Dolibarr, CDav en conserve une copie
pendant **30 jours à partir de la suppression**. Un administrateur interne
trouve **Corbeille des rendez-vous CalDAV** juste après **Rendez-vous en ligne**
dans les menus **Agenda** et **Outils** à partir de la version 6.5.7.
Il peut aussi passer par **Configuration du module CDav → Protection des données métier**
à partir de la version 6.5.6. La liste couvre l’entité active. Sélectionner la
fiche, vérifier le compte et la date de suppression puis confirmer la
restauration. Dolibarr rouvre la fiche avec son identifiant d’origine, ses dates,
sa tâche, son projet, son tiers, ses contacts et ses affectations. Si une
référence nécessaire a disparu ou si l’identifiant est occupé, la restauration
échoue et la copie reste disponible.

La copie est prise dans la transaction qui efface la fiche. Une désaffectation
simple, une consultation et une suppression d’événement d’origine CalDAV ne
créent aucune copie. Les fichiers binaires des pièces jointes gérées par DAV
sont exclus. La page signale les fichiers concernés. La restauration libère la
copie des données métier et conserve la trace de l’opération jusqu’à l’échéance.
Pour une suppression antérieure à la mise à jour, rechercher la fiche et ses
relations dans une sauvegarde Dolibarr importée dans une base séparée.

Pour retrouver aussi les restaurations des trente derniers jours dans phpMyAdmin,
choisir l’entité concernée dans cette requête.

```sql
SELECT fk_actioncomm, date_deleted, fk_user_delete, fk_calendar, client_agent,
       http_method, reason, restored_at, restored_by
FROM llx_cdav_deleted_appointment
WHERE entity = 1 AND expires_at > NOW()
ORDER BY date_deleted DESC, rowid DESC;
```

## Contacts, tiers et adhérents

La protection des liaisons CardDAV est permanente. Les coordonnées usuelles
restent éditables selon les droits Dolibarr, tandis que les données métier
suivantes sont conservées sur les objets existants :

- identité de synchronisation (UID) ;
- rattachement d’un contact ou d’un adhérent à un tiers ;
- catégories métier ;
- statut et confidentialité du contact ;
- champs de gestion du tiers et de l’adhérent qui ne sont pas des coordonnées.

L’absence d’`ORG`, de catégories ou de confidentialité dans une vCard n’efface
pas les valeurs Dolibarr. Une modification explicite des propriétés protégées
est refusée. À la création d’un contact, une organisation ne peut être rattachée
que si elle correspond sans ambiguïté à un tiers accessible dans Dolibarr.

Les contacts liés à un compte utilisateur se modifient et se désactivent dans
Dolibarr. CDav accepte leur renvoi inchangé sans écriture native, mais refuse
leurs modifications et leur suppression distante : `Contact::update()` peut
sinon répercuter les coordonnées sur le compte utilisateur lié. Les mises à jour
d’adhérents utilisent les paramètres natifs qui empêchent la synchronisation
indirecte d’un utilisateur ou d’un tiers lié.

Un `DELETE` CardDAV reste une désactivation native, sans suppression physique de
l’objet ni de ses relations. Il nécessite les droits et l’accès métier à cet
objet.

## Mise à jour

Après installation du paquet 6.3.0, désactiver puis réactiver une fois le module
CDav pour ajouter la provenance technique `actioncomm_cdav.dav_origin`. Les
identifiants, URI et UID existants sont conservés. Tous les anciens mappings
reçoivent la valeur protégée ; leur présence ne prouve pas une création CalDAV.
Une réactivation ultérieure conserve les origines déjà enregistrées.

Les anciens événements créés depuis CalDAV peuvent donc devenir protégés après
migration. Cette règle évite d’inférer une provenance que les anciennes versions
n’enregistraient pas. Une modification métier refusée doit être effectuée dans
Dolibarr.

## Présentation dans Outlook et les logiciels agenda

La description présente les **notes du rendez-vous**, puis la **Tâche** liée si
l’utilisateur peut la consulter. Ce bloc contient sa référence, son libellé et
un lien direct vers la fiche Dolibarr. Les sections **Client et contact** et
**Projet** suivent. Les paragraphes du projet et les coordonnées sont
conservés, sans pictogramme répété devant chaque ligne. L’adresse du rendez-vous
reste distincte de l’adresse du tiers. La référence d’une réservation vérifiée
figure en bas avec un libellé lisible.

La description détaillée d’un projet nécessite l’accès natif à ce projet. L’accès
au rendez-vous seul n’accorde pas cet accès. Les tâches projet et interventions
suivent également les droits de lecture de leur objet natif.

Cette présentation ne change pas les notes stockées dans Dolibarr. Le renvoi
d’une description inchangée conserve les notes natives, y compris leur format
riche. Pour un événement modifiable depuis CalDAV, les blocs client et projet
restent des informations métier ; seule la partie consacrée aux notes peut être
réimportée. Les coordonnées structurées d’une réservation publique se gèrent
dans Dolibarr, y compris lorsque la protection générale est désactivée.

Une synchronisation complète peut être nécessaire pour qu’un logiciel agenda
remplace la présentation qu’il avait mise en cache. Les tests contrôlent le
contenu iCalendar et son aller-retour ; l’affichage dans l’application Outlook
n’est pas automatisé dans cette qualification.
