<?php

use App\Models\InputSource;
use App\Services\Verbeterjehuis\RegulationService;

return [
    'step-count' => 'Stap :current van :total',
    'no-answer-given' => 'Geen antwoord ingevuld',

    'form' => [
        'subject' => 'Onderwerp',
        'other' => 'Anders',
        'add-option' => 'Voeg onderdeel toe',

        'questions' => [
            'values' => [
                'more-than' => 'Meer dan :value jaar',
            ],
        ],
    ],

    'my-plan' => [
        'label' => 'Woonplan',
        'title' => [
            'quick-scan' => 'Uw quickscan Woonplan',
            'expert' => 'Uw Woonplan',
        ],
        'info' => [
            'quick-scan' => '<p>Voor een gedetailleerd advies, kunt u de verdiepingsvragen invullen. U kunt ook de hulp van een <a href=":link">energiecoach</a> inroepen.</p>',
            'expert' => '<p>U kunt hulp van een <a href=":link">energiecoach</a> aanvragen voor extra advies</p>',
        ],
        'categories' => [
            \App\Services\UserActionPlanAdviceService::CATEGORY_COMPLETE => 'In orde',
            \App\Services\UserActionPlanAdviceService::CATEGORY_TO_DO => 'Nu aanpakken',
            \App\Services\UserActionPlanAdviceService::CATEGORY_LATER => 'Later uitvoeren',
        ],
        'cards' => [
            'add-advices' => [
                'header' => 'Selecteer een optie',
                'options' => [
                    'trashed' => [
                        'button' => 'Verwijderde maatregel terugzetten',
                        'title' => 'Maatregelen toevoegen',
                        'help' => 'Klik op een maatregel om deze weer toe te voegen aan het woonplan.',
                    ],
                    'expert' => [
                        'button' => 'Standaard maatregel toevoegen',
                        'title' => 'Naar een verdiepingsvraag',
                        'help' => 'Ga hier verder naar een verdiepingsvraag.',
                    ],
                    'add' => [
                        'button' => 'Eigen maatregel toevoegen',
                    ],
                ],
            ],
            'see-info' => 'Zie info',
            // On a card of the package SmartTwin calculated, in whichever column it is.
            'package-label' => 'Verbeterpakket',
            'regulations' => [
                'subsidy-available' => 'Subsidie mogelijk',
                'after-subsidy-cut' => 'Na aftrek subsidie',
                'loan-available' => 'Lening mogelijk',
            ],
            'investment' => 'Investering',
            'savings' => 'Besparing per jaar',
        ],
        'comments' => [
            InputSource::RESIDENT_SHORT => 'Opmerkingen bewoner',
            InputSource::COACH_SHORT => 'Opmerkingen coach',
        ],

        'loading' => 'Woonplan wordt berekend...',

        'calculations' => [
            'title' => 'Uitleg berekeningen',
            'table' => [
                'info' => 'Vraag / info',
                'value' => 'Waarde',
                'source' => 'Oorsprong',
            ],
            'description' => "<p>Voor het berekenen van de prijzen maken wij gebruik van de 'Kostenkentallen energiebesparende maatregelen' van RVO. Deze online database kun je via de volgende link vinden: <a target='_blank' rel='nofollow' href='https://digipesis.com/'>Kostenkentallen | RVO</a></p>",
            // Once the woonplan is SmartTwin's, its prices and results are SmartTwin's, not RVO's.
            'smart-twin' => '<p>De maatregelen van het verbeterpakket, hun prijzen, de besparing, de subsidie en het energielabel zijn berekend door Smart Twin.</p>',
            'values' => [
                'gas-cost' => 'Gerekend met kosten voor gas',
                'electricity-cost' => 'Gerekend met kosten voor elektriciteit',
            ],
        ],

        'uploader' => [
            'add' => 'Bestanden toevoegen',
            'help' => 'Klik op een bestand om deze te bewerken.',
            'info' => [
                'title' => 'Informatie',
                'uploaded-by' => 'Geüpload door',
                'created-at' => 'Aangemaakt op',
                'type' => 'Type bestand',
            ],
            'form' => [
                'header' => 'Bestand bewerken',
                'header-view' => 'Bestand bekijken',
                'title' => [
                    'label' => 'Titel',
                ],
                'description' => [
                    'label' => 'Beschrijving',
                ],
                'tag' => [
                    'label' => 'Type bestand',
                ],
                'share-with-cooperation' => [
                    'label' => 'Met cooperatie delen',
                    'options' => [
                        'show' => 'Zichtbaar voor cooperatie',
                        'hide' => 'Niet zichtbaar voor cooperatie',
                    ],
                ],
                'download' => [
                    'title' => 'Downloaden',
                ],
                'delete' => [
                    'title' => 'Verwijderen',
                    'confirm' => 'Weet je zeker dat je dit bestand wilt verwijderen?',
                ],
            ],
        ],
        'downloads' => [
            'file-is-processing' => 'Rapportage wordt gemaakt..',
            'download-report' => 'Download bestaande rapportage',
            'create-report' => 'Maak rapportage',
        ],
        // The woonplan before there is one: the resident still has to do the check in SmartTwin.
        'start-check' => [
            'body' => '<p>Waar begin je met het verduurzamen van je huis?</p>
<p>Vul deze verbetercheck in en ontdek alvast welke maatregelen voor jou interessant zijn. Samen met je energiecoach kun je straks een passend woonplan maken.</p>',
        ],

        // The check is done and SmartTwin is working on the advice.
        'awaiting-advice' => [
            'body' => '<p>Je verbetercheck is binnen. We stellen je woonplan samen.</p>
<p>Dit duurt meestal niet lang. Zodra het klaar is kom je hier vanzelf terecht.</p>',
        ],

        // A new advice of SmartTwin on its way to a woonplan that is already there; see WoonplanFreshness.
        'smarttwin-import' => [
            'loading' => 'Het nieuwe advies wordt verwerkt in je woonplan...',
            'processing' => [
                'title' => 'Je woonplan wordt bijgewerkt',
                // No promise to reload by itself: with a modal open the page asks for a click instead.
                'text' => 'Er is een nieuw advies van SmartTwin binnengekomen. We verwerken het in je woonplan en laten het je weten zodra dat klaar is.',
            ],
            'updated' => [
                'title' => 'Je woonplan is bijgewerkt',
                'text' => 'Het nieuwe advies uit SmartTwin staat in je woonplan. Laad de pagina opnieuw om het te zien.',
                'reload' => 'Woonplan opnieuw laden',
            ],
        ],

        // The woonplan while a coach works on it in SmartTwin (woonplan design "Processen woonplan
        // bewoner", "Teksten op woonplanpagina bij vergrendeling door coach").
        'lock' => [
            'awaiting' => [
                'title' => 'Nog even geduld.',
                'text' => 'Jouw energiecoach werkt aan jouw woonplan. Zodra deze gereed is, kun je hier zien welke maatregelen voor jou het meest geschikt zijn, hoeveel je ermee kunt besparen en welke kosten en subsidies je kunt verwachten. Heb je vragen? <a href=":link">Neem dan contact op met jouw coach.</a>',
            ],
            'locked' => [
                'title' => 'Jouw woonplan',
                'text' => 'Hier is jouw woonplan zoals je die met de energiecoach hebt besproken. Om ongewenste wijzigingen te voorkomen, is hij vergrendeld totdat de energiecoach klaar is. Later kun je zelf weer aanpassingen doen, bijvoorbeeld aangeven dat je een maatregel hebt uitgevoerd.',
            ],
            'done' => [
                'title' => 'Jouw woonplan',
                'text' => 'Hier is jouw woonplan zoals je die met de energiecoach hebt besproken. Als je wilt kun je nu zelf aanpassingen doen, bijvoorbeeld aangeven dat je een maatregel hebt uitgevoerd.',
            ],
        ],
        // Above every quick scan page for a coach while the woonplan is the resident's quick scan;
        // see SmartTwinCoachNoticeComposer.
        'coach-notice' => [
            'text' => "De bewoner heeft een quickscan woonplan gemaakt. Ga eerst naar 'Gegevens woning bekijken', daarna kun je hier het 'Woonplan aanpassen'.",
            'adjust' => 'Woonplan aanpassen',
            'warning' => 'Let op: je moet de woninggegevens nog handmatig in Smart Twin overnemen.',
        ],
        // The (i) of a SmartTwin card: what SmartTwin says about the advice (SmartTwinAdviceDetails).
        'smart-twin-details' => [
            'title' => 'Volgens SmartTwin',
            'now' => 'Nu',
            'after' => 'Na de maatregel',
            'unchanged' => 'Blijft zoals het is',
            'rc-value' => 'Rc-waarde',
            'area' => 'Oppervlak',
            'insulated-area' => 'Te isoleren oppervlak',
            'elements' => [
                'facade' => 'Gevel',
                'roof' => 'Dak',
                'floor' => 'Vloer',
                'crawlspace' => 'Kruipruimte',
                'windows' => 'Ramen',
                'doors' => 'Deuren',
                'panels' => 'Panelen',
                'pv' => 'Zonnepanelen',
                'ventilation' => 'Ventilatie',
                'heating' => 'Verwarming',
                'hot-water' => 'Warm tapwater',
                'cooling' => 'Koeling',
                'solar-thermal' => 'Zonneboiler',
            ],
            'shapes' => [
                'flat' => 'plat dak',
                'pitched' => 'hellend dak',
            ],
        ],
        // "Gegevens woning bekijken", in the stuurgroep's design "Huidige toestand" (decision
        // 2026-11-10-smarttwin-huidige-toestand-indeling).
        'house-data' => [
            'button' => 'Gegevens woning bekijken',
            'title' => 'Gegevens van je woning',
            'intro' => 'Zo is je woning nu, zoals Smart Twin haar kent.',
            'back' => 'Terug naar het woonplan',
            'according-to' => 'Volgens Smart Twin, berekening van :date',
            'characteristics' => 'Woningkenmerken',
            'address' => 'Adres',
            'residents' => 'Aantal bewoners',
            'energy' => 'Energie',
            'building' => 'Bouwkundig',
            'installations' => 'Installaties',
            'columns' => [
                'part' => 'Bouwdeel',
                'execution' => 'Uitvoering',
                'quality' => 'Kwaliteit',
                'area' => 'Oppervlak',
                'installation' => 'Installatie',
                'summary' => 'Wat er is',
            ],
            'toggle' => 'Details tonen of verbergen',
            'energy-labels' => [
                'costs' => 'Energiekosten',
                'gas' => 'Gasverbruik',
                'electricity' => 'Elektriciteitsverbruik',
                'production' => 'Elektriciteitsopwekking',
                'warmth' => 'Warmteverbruik',
                'co2' => 'CO₂-uitstoot',
                'heat-demand' => 'Netto warmtebehoefte',
                'heating-standard' => 'Standaard voor woningisolatie',
            ],
            'energy-values' => [
                'costs' => '€ :value per maand',
                'gas' => ':value m³ per jaar',
                'electricity' => ':value kWh per jaar',
                'production' => ':value kWh per jaar',
                'warmth' => ':value GJ per jaar',
                'co2' => ':value kg per jaar',
                'heat-demand' => ':value kWh/m² per jaar',
                'heating-standard' => ':value kWh/m² per jaar',
            ],
            'parts' => [
                'facade' => 'Gevel',
                'roof' => 'Dak',
                'floor' => 'Vloer',
                'crawlspace' => 'Kruipruimte',
                'windows' => 'Ramen',
                'doors' => 'Deuren',
                'panels' => 'Panelen',
                'heating' => 'Verwarming',
                'hot-water' => 'Warm tapwater',
                'ventilation' => 'Ventilatie',
                'pv' => 'Zonnepanelen',
                'solar-thermal' => 'Zonneboiler',
                'cooling' => 'Koeling',
            ],
            // An installation's properties, by the question they answer; a question not listed
            // shows by its own name.
            'properties' => [
                'heat-source' => 'Opwekker',
                'boiler-type' => 'Type ketel',
                'heat-pump-type' => 'Type warmtepomp',
                'building-heating-application' => 'Afgifte',
                'heat-source-warm-tap-water' => 'Toestel',
                'ventilation-type' => 'Systeem',
                'ventilation-heat-recovery' => 'Warmteterugwinning',
                'solar-panel-count' => 'Aantal panelen',
                'total-installed-power' => 'Totaal vermogen',
                'solar-panel-peak-power' => 'Vermogen per paneel',
                'solar-panel-orientation' => 'Oriëntatie',
                'solar-panel-angle' => 'Hellingshoek',
                'hot-water' => [
                    'cw-class' => 'CW-klasse',
                    'combi' => 'Combitoestel',
                    'storage-vessel' => 'Voorraadvat',
                ],
                'cooling' => [
                    'type' => 'Soort',
                    'carrier' => 'Energiedrager',
                    'source' => 'Bron',
                ],
                'solar-thermal' => [
                    'area' => 'Oppervlak',
                    'orientation' => 'Oriëntatie',
                    'inclination' => 'Hellingshoek',
                ],
            ],
            'summaries' => [
                'pv' => '{1} :count paneel, :power Wp|[0,*] :count panelen, :power Wp',
                'no-pv' => 'Geen zonnepanelen',
                'doors' => '{1} :count deur|[2,*] :count deuren',
            ],
            // SmartTwin's codes for what the dossier has no question for (SmartTwinLabels).
            'codes' => [
                'facade-types' => [
                    0 => 'Steensmuur',
                    1 => 'Spouwmuur',
                    2 => 'HSB-gevel',
                ],
                'floor-types' => [
                    0 => 'Vloer op zand',
                    1 => 'Houten balklaag',
                    2 => 'Betonvloer',
                ],
                'roof-types' => [
                    0 => 'Houten balklaag',
                    1 => 'Betonvloer',
                    2 => 'Dakplaat',
                ],
                'roof-shapes' => [
                    'pitched' => 'Hellend dak',
                    'flat' => 'Plat dak',
                ],
                // Where SmartTwin has a code for "unknown" it is left out, and not shown.
                'cw-classes' => [
                    0 => 'CW1',
                    1 => 'CW1+',
                    2 => 'CW2',
                    3 => 'CW3',
                    4 => 'CW4',
                    5 => 'CW5',
                    6 => 'CW6',
                ],
                'cooling-carriers' => [
                    0 => 'Elektriciteit',
                    1 => 'Gas',
                    2 => 'Externe koude',
                    3 => 'Stookolie',
                    4 => 'Biomassa',
                    5 => 'Biomassa',
                    6 => 'Biomassa',
                ],
                'heat-pump-sources' => [
                    1 => 'Bodem',
                    2 => 'Grondwater',
                    3 => 'Oppervlaktewater',
                    4 => 'Buitenlucht',
                    5 => 'Ventilatielucht',
                    6 => 'HT-bron',
                ],
            ],
            'rc-value' => 'Rc :value m²K/W',
            'no-crawlspace' => 'Geen kruipruimte',
            'yes' => 'Ja',
            'no' => 'Nee',
            'executed-badge' => 'Uitgevoerd',
            'executed' => ':measure uitgevoerd op :date',
        ],
                // "Maatregel uitgevoerd" (woonplan design "Processen woonplan bewoner").
        'executed' => [
            'button' => 'Uitgevoerd',
            'title' => ':measure uitgevoerd',
            'date' => 'Datum uitvoering',
            'description' => 'Omschrijving',
            'documents' => 'Documenten uploaden',
            'documents-help' => 'Bijvoorbeeld de factuur. Je vindt ze daarna ook bij je bestanden.',
            'save' => 'Opslaan',
            'cancel' => 'Annuleren',
            'undo' => 'Toch niet uitgevoerd',
            'edit' => 'Bekijken of wijzigen',
            'executed-on' => 'Uitgevoerd op :date',
            // An executed measure that a new SmartTwin calculation put back in the package.
            'advised-again' => 'Uitgevoerd op :date, maar opnieuw geadviseerd: pas je woning aan in SmartTwin',
        ],
        // "Gekozen pakket" under the columns of a SmartTwin woonplan (woonplan design "Pagina 2").
        'package-results' => [
            'title' => 'Gekozen pakket',
            'costs-title' => 'Kosten kolom Nu aanpakken',
            'benefits-title' => 'Besparingen en voordelen gekozen pakket',
            'costs' => 'Kosten',
            'total' => 'Totaal Nu aanpakken',
            'no-costs' => 'Geen kosten bekend',
            'savings' => 'Besparing',
            'per-year' => 'per jaar',
            'subsidy' => 'Subsidie totaal',
            'energy-label' => 'Energielabel',
            'gas' => 'Gasverbruik',
            'electricity' => 'Stroomverbruik',
            'co2-savings' => 'CO2-besparing',
            'broken' => 'Verbeterpakket aangepast,',
            'broken-link' => 'klik hier om een nieuwe berekening te maken.',
            'adjust' => 'Maatregelpakket aanpassen',
            'adjust-warning' => "Let op: bij een herberekening worden alle maatregelen in de kolommen 'Nu aanpakken' en 'Later uitvoeren' gereset!",
            'adjust-confirm' => 'Verder naar SmartTwin',
            'adjust-cancel' => 'Annuleren',
        ],
        'smarttwin' => [
            'button' => 'Doe de verbetercheck',
            'redirecting' => 'Je wordt ingelogd bij SmartTwin…',
            'noscript' => 'Klik op de knop om verder te gaan naar SmartTwin.',
            'continue' => 'Verder naar SmartTwin',
            // Above a woonplan from before SmartTwin: its first advice replaces the calculated measures.
            'report-first' => [
                'title' => 'Maak eerst een rapportage',
                'text' => 'Het woonplan wordt voortaan opgesteld met SmartTwin. Zodra SmartTwin het eerste advies terugstuurt, vervangt dat de berekende maatregelen in dit woonplan. Wil je het huidige woonplan bewaren? Maak dan eerst een rapportage met de knop "Maak rapportage" onderaan deze pagina, voordat je de verbetercheck doet.',
            ],
            'errors' => [
                'not_configured' => 'Er is nog geen SmartTwin-account voor je beschikbaar. Probeer het later opnieuw.',
                'advice_in_progress' => 'Het adviesgesprek voor dit adres is op dit moment door een andere gebruiker geopend. Probeer het later opnieuw.',
                'unsupported_role' => 'SmartTwin is niet beschikbaar voor je huidige rol.',
                'failed' => 'Er ging iets mis bij het openen van SmartTwin. Probeer het later opnieuw.',
            ],
        ],
    ],
    'my-regulations' => [
        'loading' => 'Maatregelen worden berekend...',
        'provider' => [
            'to' => 'Naar aanbieder',
        ],
        'refreshed' => [
            'not' => 'Regelingen zijn nog niet opgehaald',
            'last' => 'Laatst geupdate om :date',
            'busy' => 'Wordt ververst..',
            'ready' => 'Ververs regelingen',
            'not-available' => 'Het is niet mogelijk uw regelingen te verversen',
        ],
        'categories' => [
            RegulationService::SUBSIDY => 'Subsidies (:count)',
            RegulationService::LOAN => 'Leningen (:count)',
            RegulationService::OTHER => 'Overige (:count)',
        ],
        'container' => [
            'intro' => [
                RegulationService::SUBSIDY => 'Er zijn de volgende subsidieregelingen beschikbaar voor jouw situatie:',
                RegulationService::LOAN => 'Er zijn de volgende leningen beschikbaar in jouw gemeente:',
                RegulationService::OTHER => 'Andere beschikbare regelingen:',
            ],
        ]
    ],
];
