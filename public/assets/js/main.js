"use strict";

(function () {
  var sidebarStorageKey = "adminHMD.sidebarMini";
  var themeStorageKey = "adminHMD.colorTheme";
  var desktopMedia = "(min-width: 992px)";

  function onReady(callback) {
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", callback);
      return;
    }

    callback();
  }

  function isDesktop() {
    return window.matchMedia(desktopMedia).matches;
  }

  function canUseStorage() {
    try {
      var testKey = sidebarStorageKey + ".test";
      window.localStorage.setItem(testKey, "1");
      window.localStorage.removeItem(testKey);
      return true;
    } catch {
      // Stockage refusé par le navigateur (navigation privée, cookies bloqués) : préférences non mémorisées
      return false;
    }
  }

  function getSavedMiniState(storageAvailable) {
    if (!storageAvailable) {
      return false;
    }

    return window.localStorage.getItem(sidebarStorageKey) === "true";
  }

  function saveMiniState(storageAvailable, isMini) {
    if (storageAvailable) {
      window.localStorage.setItem(sidebarStorageKey, String(isMini));
    }
  }

  function getPreferredTheme(storageAvailable) {
    var savedTheme = storageAvailable ? window.localStorage.getItem(themeStorageKey) : "";

    if (savedTheme === "dark" || savedTheme === "light") {
      return savedTheme;
    }

    if (window.matchMedia?.("(prefers-color-scheme: dark)").matches) {
      return "dark";
    }

    return "light";
  }

  function setClass(element, className, enabled) {
    if (enabled) {
      element.classList.add(className);
    } else {
      element.classList.remove(className);
    }
  }

  // Lignes du tableau masquées quand elles ne contiennent pas le texte recherché
  function filterRows(table, query) {
    var rows = table.querySelectorAll("tbody tr");

    Array.prototype.forEach.call(rows, function (row) {
      row.hidden = query !== "" && !row.textContent.toLowerCase().includes(query);
    });
  }

  onReady(function () {
    var body = document.body;
    var sidebarToggle = document.querySelector("[data-sidebar-toggle]");
    var themeToggles = document.querySelectorAll("[data-theme-toggle]");
    var themeIcons = document.querySelectorAll("[data-theme-icon]");
    var closeButtons = document.querySelectorAll("[data-sidebar-close]");
    var sidebarLinks = document.querySelectorAll(".sidebar-nav .nav-link");
    var mediaQuery = window.matchMedia(desktopMedia);
    var storageAvailable = canUseStorage();

    function initValidation() {
      var forms = document.querySelectorAll(".needs-validation");

      Array.prototype.forEach.call(forms, function (form) {
        form.addEventListener("submit", function (event) {
          if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
          }

          form.classList.add("was-validated");
        });
      });
    }

    function initTableSearch() {
      var searchInputs = document.querySelectorAll("[data-table-search]");

      Array.prototype.forEach.call(searchInputs, function (input) {
        var tableId = input.dataset.tableSearch;
        var table = document.getElementById(tableId);

        if (!table) {
          return;
        }

        input.addEventListener("input", function () {
          filterRows(table, input.value.trim().toLowerCase());
        });
      });
    }

    function updateThemeControls(theme) {
      var nextTheme = theme === "dark" ? "light" : "dark";
      var label = "Switch to " + nextTheme + " mode";
      var iconClass = theme === "dark" ? "bi bi-sun" : "bi bi-moon-stars";

      Array.prototype.forEach.call(themeToggles, function (button) {
        button.setAttribute("aria-label", label);
        button.setAttribute("title", label);
      });

      Array.prototype.forEach.call(themeIcons, function (icon) {
        icon.className = iconClass;
      });
    }

    function applyTheme(theme) {
      document.documentElement.dataset.theme = theme;
      document.documentElement.dataset.bsTheme = theme;

      if (storageAvailable) {
        window.localStorage.setItem(themeStorageKey, theme);
      }

      updateThemeControls(theme);
    }

    function initThemeToggle() {
      applyTheme(getPreferredTheme(storageAvailable));

      Array.prototype.forEach.call(themeToggles, function (button) {
        button.addEventListener("click", function () {
          var currentTheme = document.documentElement.dataset.theme === "dark" ? "dark" : "light";
          applyTheme(currentTheme === "dark" ? "light" : "dark");
        });
      });
    }

    initValidation();
    initTableSearch();
    initThemeToggle();

    if (!sidebarToggle) {
      return;
    }

    function setToggleExpanded() {
      var expanded = isDesktop()
        ? !body.classList.contains("sidebar-mini")
        : body.classList.contains("sidebar-open");

      sidebarToggle.setAttribute("aria-expanded", String(expanded));
    }

    function closeMobileSidebar() {
      body.classList.remove("sidebar-open");
      setToggleExpanded();
    }

    function toggleSidebar() {
      if (isDesktop()) {
        body.classList.toggle("sidebar-mini");
        saveMiniState(storageAvailable, body.classList.contains("sidebar-mini"));
      } else {
        body.classList.toggle("sidebar-open");
      }

      setToggleExpanded();
    }

    function addCloseHandlers(items) {
      Array.prototype.forEach.call(items, function (item) {
        item.addEventListener("click", function () {
          if (!isDesktop()) {
            closeMobileSidebar();
          }
        });
      });
    }

    if (getSavedMiniState(storageAvailable) && isDesktop()) {
      body.classList.add("sidebar-mini");
    }

    sidebarToggle.addEventListener("click", toggleSidebar);
    addCloseHandlers(closeButtons);
    addCloseHandlers(sidebarLinks);
    setToggleExpanded();

    function handleBreakpointChange() {
      if (isDesktop()) {
        body.classList.remove("sidebar-open");
        setClass(body, "sidebar-mini", getSavedMiniState(storageAvailable));
      } else {
        body.classList.remove("sidebar-mini");
      }

      setToggleExpanded();
    }

    mediaQuery.addEventListener("change", handleBreakpointChange);
  });

  // Interrupteurs (case à cocher role="switch") : aria-checked suit l'état de la case
  document.addEventListener("change", function (event) {
    var champ = event.target;
    if (champ.matches?.('input[type="checkbox"][role="switch"]')) {
      champ.setAttribute("aria-checked", champ.checked ? "true" : "false");
    }
  });

  // Filtres : rien ne s'applique tout seul. Le bouton [data-appliquer] du formulaire envoie les filtres ; dès qu'un
  // champ change, il s'allume (classe is-attente) et la mention « Filtres modifiés » apparaît à côté. Les boutons
  // [data-apres-filtres] (exports…) attendent alors que les filtres soient appliqués : le fichier correspond toujours
  // à la liste affichée. Un champ dans [data-hors-filtres] (données à extraire, montant…) ne compte pas.
  function initFiltres() {
    document.querySelectorAll("form").forEach(function (form) {
      var boutons = form.querySelectorAll("[data-appliquer]");
      var bouton = boutons[0];
      if (!bouton) {
        return;
      }
      var note = document.createElement("span");
      note.className = "filtres-note";
      note.setAttribute("role", "status");
      bouton.insertAdjacentElement("afterend", note);
      var modifie = false;
      var marquer = function (event) {
        if (modifie || event.target.closest("[data-hors-filtres]") || !event.target.name) {
          return;
        }
        modifie = true;
        form.classList.add("filtres-modifies");
        boutons.forEach(function (b) {
          b.classList.add("is-attente");
        });
        note.innerHTML = '<i class="bi bi-arrow-left-short" aria-hidden="true"></i>Filtres modifiés : cliquez sur « ' + bouton.textContent.trim() + " »";
        form.querySelectorAll("[data-apres-filtres]").forEach(function (b) {
          b.disabled = true;
          b.title = "Appliquez d’abord les filtres";
        });
      };
      form.addEventListener("change", marquer);
      form.addEventListener("input", marquer);
    });
  }
  onReady(initFiltres);

  // Filtres à choix multiple ([data-multi]) liés entre eux, dans un même formulaire :
  //  - le résumé du bouton suit les cases cochées (« Tous », le libellé, ou « N choisis ») ;
  //  - [data-equivalent="cle"] : une valeur cochée dans un filtre masque (et décoche) les valeurs de même clé des autres
  //    filtres (ex. « Orphelin » du statut OEV et de la vulnérabilité ; « Handicap ») ;
  //  - [data-pour-type="scolaire|formation"] (option ou bloc de filtre) : affiché seulement si ce type d'appui est coché
  //    dans le filtre « type[] », ou si aucun ne l'est ; masqué, ses cases sont décochées.
  function initFiltresLies() {
    document.querySelectorAll("form").forEach(function (form) {
      var listes = form.querySelectorAll("[data-multi]");
      if (!listes.length) {
        return;
      }
      var resumer = function (liste) {
        var bouton = liste.querySelector("[data-multi-resume]");
        if (!bouton) {
          return;
        }
        var cochees = Array.prototype.filter.call(liste.querySelectorAll('input[type="checkbox"]'), function (c) {
          return c.checked && !c.closest("[hidden]");
        });
        bouton.textContent = cochees.length === 0 ? (liste.dataset.tous || "Tous")
          : (cochees.length === 1 ? cochees[0].closest(".form-check").querySelector("label").textContent.trim() : cochees.length + " choisis");
      };
      var masquer = function (element, cache) {
        element.hidden = cache;
        if (cache) {
          element.querySelectorAll('input[type="checkbox"]:checked').forEach(function (c) {
            c.checked = false;
          });
        }
      };
      var maj = function () {
        // Types d'appui cochés (aucun : tous)
        var types = Array.prototype.map.call(form.querySelectorAll('input[name="type[]"]:checked'), function (c) {
          return c.value;
        });
        form.querySelectorAll("[data-pour-type]").forEach(function (element) {
          masquer(element, types.length > 0 && types.indexOf(element.dataset.pourType) === -1);
        });
        // Équivalences : clés cochées, par filtre
        form.querySelectorAll("[data-equivalent]").forEach(function (caseA) {
          var listeA = caseA.closest("[data-multi]");
          var ailleurs = Array.prototype.some.call(form.querySelectorAll('[data-equivalent="' + caseA.dataset.equivalent + '"]:checked'), function (caseB) {
            return caseB.closest("[data-multi]") !== listeA;
          });
          masquer(caseA.closest(".form-check"), ailleurs);
        });
        listes.forEach(resumer);
      };
      form.addEventListener("change", function (event) {
        if (event.target.closest("[data-multi]")) {
          maj();
        }
      });
      maj();
    });
  }
  onReady(initFiltresLies);

  // Fenêtres (modales) contenant un formulaire : en cas d'erreur de saisie renvoyée par le serveur, la fenêtre se
  // rouvre (par le même bouton, qui la remplit comme avant), la saisie est remise et chaque champ en erreur est
  // signalé (cadre rouge et message sous le champ), au lieu d'une simple notification.
  function initModalesErreurs() {
    var boutonsDe = function (modale) {
      return Array.prototype.slice.call(document.querySelectorAll('[data-bs-target="#' + modale.id + '"]'));
    };
    // Bouton qui a ouvert la fenêtre (rang parmi les boutons qui l'ouvrent)
    document.addEventListener("show.bs.modal", function (event) {
      var modale = event.target;
      if (modale.id) {
        modale.dataset.declencheur = event.relatedTarget ? String(boutonsDe(modale).indexOf(event.relatedTarget)) : "";
      }
    });
    var champCache = function (form, nom, valeur) {
      var champ = form.querySelector('input[type="hidden"][name="' + nom + '"]');
      if (!champ) {
        champ = document.createElement("input");
        champ.type = "hidden";
        champ.name = nom;
        form.appendChild(champ);
      }
      champ.value = valeur;
    };
    document.addEventListener("submit", function (event) {
      var form = event.target;
      var modale = form.closest(".modal");
      if (modale && modale.id && (form.getAttribute("method") || "").toLowerCase() === "post") {
        champCache(form, "_modale", modale.id);
        champCache(form, "_modale_declencheur", modale.dataset.declencheur || "");
      }
    }, true);

    var bloc = document.getElementById("erreurs-formulaire");
    var donnees = null;
    try {
      donnees = bloc ? JSON.parse(bloc.textContent) : null;
    } catch {
      donnees = null;
    }
    var modale = donnees && donnees.modale ? document.getElementById(donnees.modale) : null;
    if (!modale || !window.bootstrap) {
      return;
    }
    var champsDe = function (nom) {
      return modale.querySelectorAll('[name="' + nom + '"], [name="' + nom + '[]"]');
    };
    var restaurer = function () {
      Object.keys(donnees.anciens || {}).forEach(function (nom) {
        var valeur = donnees.anciens[nom];
        champsDe(nom).forEach(function (champ) {
          if (champ.type === "file") {
            return;
          }
          if (champ.type === "radio" || champ.type === "checkbox") {
            champ.checked = Array.isArray(valeur) ? valeur.map(String).indexOf(champ.value) !== -1 : String(valeur) === champ.value;
          } else if (!Array.isArray(valeur) && valeur !== null && typeof valeur !== "object") {
            champ.value = valeur;
          }
          champ.dispatchEvent(new Event("change", { bubbles: true }));
        });
      });
    };
    var signaler = function () {
      var horsChamp = [];
      Object.keys(donnees.erreurs || {}).forEach(function (cle) {
        var message = donnees.erreurs[cle][0];
        var champs = champsDe(cle.split(".")[0]);
        if (!champs.length) {
          horsChamp.push(message);
          return;
        }
        var dernier = champs[champs.length - 1];
        // Champ dans une partie pliée (ex. « Absent de la liste : l'ajouter ») : la déplier
        var plie = dernier.closest("details");
        if (plie) {
          plie.open = true;
        }
        // Champ déjà signalé par la page elle-même (cadre et message) : rien à ajouter
        var dejaSignale = dernier.classList.contains("is-invalid");
        champs.forEach(function (champ) {
          champ.classList.add("is-invalid");
        });
        // Message sous le champ (sous son groupe : montant + unité, choix multiples)
        var ancre = dernier.closest(".input-group, .oev-choix, .btn-group, .form-check") || dernier;
        if (!dejaSignale && !ancre.parentElement.querySelector(".invalid-feedback.d-block[data-erreur-serveur]")) {
          var texte = document.createElement("div");
          texte.className = "invalid-feedback d-block";
          texte.dataset.erreurServeur = "";
          texte.textContent = message;
          ancre.insertAdjacentElement("afterend", texte);
        }
        // Le cadre rouge disparaît dès que le champ est corrigé
        champs.forEach(function (champ) {
          champ.addEventListener("input", function () {
            champs.forEach(function (c) { c.classList.remove("is-invalid"); });
          }, { once: true });
        });
      });
      // Erreurs sans champ dans la fenêtre : en tête, sauf si la page les y affiche déjà
      if (horsChamp.length && !modale.querySelector(".alert-danger")) {
        var corps = modale.querySelector(".modal-body") || modale.querySelector(".modal-content");
        var alerte = document.createElement("div");
        alerte.className = "alert alert-danger small";
        alerte.textContent = horsChamp.join(" ");
        corps.insertAdjacentElement("afterbegin", alerte);
      }
      var premier = modale.querySelector(".is-invalid");
      if (premier) {
        premier.focus();
      }
    };
    // Fenêtre déjà rouverte par la page (qui remet elle-même la saisie) : seulement signaler les champs
    var instance = window.bootstrap.Modal.getInstance(modale);
    if (instance && (instance._isShown || modale.classList.contains("show"))) {
      if (modale.classList.contains("show") && !instance._isTransitioning) {
        signaler();
      } else {
        modale.addEventListener("shown.bs.modal", signaler, { once: true });
      }
      return;
    }
    modale.addEventListener("shown.bs.modal", function () {
      restaurer();
      signaler();
    }, { once: true });
    // Même bouton qu'avant (la page remplit la fenêtre comme au premier clic), sinon ouverture directe
    var bouton = boutonsDe(modale)[parseInt(donnees.declencheur, 10)];
    if (bouton && !bouton.disabled) {
      bouton.click();
    } else {
      window.bootstrap.Modal.getOrCreateInstance(modale).show();
    }
  }
  // Après les scripts des pages (certaines rouvrent elles-mêmes leur fenêtre)
  onReady(function () {
    window.setTimeout(initModalesErreurs, 0);
  });

  // Champs date : année sur 4 chiffres. Sans maximum, le navigateur laisse saisir une année jusqu'à 6 chiffres.
  function initDates() {
    document.querySelectorAll('input[type="date"]').forEach(function (champ) {
      if (!champ.max) {
        champ.max = "9999-12-31";
      }
      if (!champ.min) {
        champ.min = "1900-01-01";
      }
    });
  }
  onReady(initDates);

  // data-vider="champ" : vide ce champ quand celui-ci change (ex. la province quand la région change).
  document.addEventListener("change", function (event) {
    var champ = event.target.closest?.("[data-vider]");
    var aVider = champ?.form && champ.form.elements.namedItem(champ.dataset.vider);
    if (aVider) {
      aVider.value = "";
      aVider.dispatchEvent(new Event("change", { bubbles: true }));
    }
  });

  // Listes liées : <select data-depend-de="region_id"> dont les options [data-parent] suivent la valeur de ce champ
  // (ex. les provinces de la région choisie). Sans valeur, la liste est masquée et n'est pas envoyée.
  function initListesLiees() {
    document.querySelectorAll("select[data-depend-de]").forEach(function (liste) {
      var parent = liste.form && liste.form.elements.namedItem(liste.dataset.dependDe);
      if (!parent) {
        return;
      }
      var bloc = liste.closest("[data-depend-bloc]") || liste;
      var maj = function () {
        var valeur = parent.value;
        Array.prototype.forEach.call(liste.options, function (option) {
          if (option.dataset.parent !== undefined) {
            option.hidden = option.disabled = option.dataset.parent !== valeur;
          }
        });
        if (liste.selectedOptions[0]?.disabled) {
          liste.value = "";
        }
        bloc.hidden = valeur === "";
        liste.disabled = valeur === "";
      };
      parent.addEventListener("change", maj);
      maj();
    });
  }
  onReady(initListesLiees);

  // Recherche dans une longue liste déroulante (écoles, établissements…) : <div data-recherche-liste> contient le champ
  // de recherche et le bouton [data-rechercher-liste] ; la liste <select> suit ce bloc. Le bouton (ou Entrée) applique la
  // recherche : un seul résultat est choisi d'office, sinon la liste filtrée s'ouvre.
  function rechercherDansLaListe(bloc) {
    var champ = bloc.querySelector('input[type="search"]');
    var liste = bloc.nextElementSibling;
    while (liste && liste.tagName !== "SELECT") {
      liste = liste.nextElementSibling;
    }
    if (!champ || !liste) {
      return;
    }
    // Le filtrage lui-même est fait par le script de la page, à l'événement « input »
    champ.dispatchEvent(new Event("input", { bubbles: true }));
    // Choix réels seulement : ni le choix vide, ni « Autre », ni les actions (« + Ajouter… », valeur en « __ »)
    var trouvees = Array.prototype.filter.call(liste.options, function (o) {
      return o.value !== "" && o.value !== "autre" && o.value.indexOf("__") !== 0 && !o.hidden
        && !(o.parentElement.tagName === "OPTGROUP" && o.parentElement.hidden);
    });
    var terme = champ.value.trim().toLowerCase();
    var exacte = trouvees.filter(function (o) {
      return o.text.trim().toLowerCase() === terme;
    });
    var choisie = exacte.length === 1 ? exacte[0] : (trouvees.length === 1 ? trouvees[0] : null);
    if (terme !== "" && choisie) {
      liste.value = choisie.value;
      liste.dispatchEvent(new Event("change", { bubbles: true }));
      liste.focus();
      return;
    }
    liste.focus();
    try {
      liste.showPicker();
    } catch {
      // Ouverture de la liste non prise en charge par ce navigateur : elle reste simplement sélectionnée
    }
  }

  document.addEventListener("click", function (event) {
    var bouton = event.target.closest?.("[data-rechercher-liste]");
    if (bouton) {
      event.preventDefault();
      rechercherDansLaListe(bouton.closest("[data-recherche-liste]"));
    }
  });

  // Entrée dans le champ de recherche : même effet que le bouton, sans envoyer le formulaire (capture : avant les
  // autres gestionnaires de la page, ex. « Entrée = étape suivante » du formulaire de dossier)
  document.addEventListener("keydown", function (event) {
    var bloc = event.key === "Enter" && event.target.closest?.("[data-recherche-liste]");
    if (bloc && event.target.matches('input[type="search"]')) {
      event.preventDefault();
      event.stopPropagation();
      rechercherDansLaListe(bloc);
    }
  }, true);

  // Blocs pliables (filtres, données à extraire…) : <div data-repliable="cle" [data-replie]> contenant le bouton
  // [data-repliable-bouton] et le contenu [data-repliable-corps]. L'état choisi est mémorisé dans ce navigateur ;
  // data-replie = plié par défaut.
  function initRepliables() {
    document.querySelectorAll("[data-repliable]").forEach(function (bloc) {
      var bouton = bloc.querySelector("[data-repliable-bouton]");
      var corps = bloc.querySelector("[data-repliable-corps]");
      if (!bouton || !corps) {
        return;
      }
      var cle = "oev.repli." + bloc.dataset.repliable;
      var memorise = null;
      try {
        memorise = window.localStorage.getItem(cle);
      } catch {
        // Stockage indisponible : état par défaut
      }
      var appliquer = function (plie) {
        corps.hidden = plie;
        bouton.setAttribute("aria-expanded", plie ? "false" : "true");
        bloc.classList.toggle("est-replie", plie);
      };
      appliquer(memorise === null ? bloc.hasAttribute("data-replie") : memorise === "1");
      bouton.addEventListener("click", function () {
        var plie = !corps.hidden;
        appliquer(plie);
        try {
          window.localStorage.setItem(cle, plie ? "1" : "0");
        } catch {
          // Préférence non mémorisée
        }
      });
    });
  }
  onReady(initRepliables);

  // Menu latéral : garde sa position de défilement d'une page à l'autre (sinon il remonte en haut à chaque
  // chargement) et, si l'entrée de la page ouverte est hors de vue, la ramène au milieu du menu.
  function initDefilementMenu() {
    var menu = document.getElementById("adminSidebar");
    if (!menu) {
      return;
    }
    var cle = "oev.menu.defilement";
    try {
      var memorise = window.sessionStorage.getItem(cle);
      if (memorise !== null) {
        menu.scrollTop = Number(memorise) || 0;
      }
    } catch {
      // Stockage indisponible : le menu part du haut
    }
    var actif = menu.querySelector(".sidebar-nav .nav-link.active");
    if (actif) {
      var zone = menu.getBoundingClientRect();
      var lien = actif.getBoundingClientRect();
      if (lien.top < zone.top || lien.bottom > zone.bottom) {
        menu.scrollTop += lien.top - zone.top - (zone.height - lien.height) / 2;
      }
    }
    window.addEventListener("pagehide", function () {
      try {
        window.sessionStorage.setItem(cle, String(menu.scrollTop));
      } catch {
        // Position non mémorisée
      }
    });
  }
  onReady(initDefilementMenu);

  // Lien « Page précédente » (remplace href="javascript:…", interdit par la CSP)
  document.addEventListener("click", function (event) {
    if (event.target.closest?.("[data-page-precedente]")) {
      event.preventDefault();
      window.history.back();
    }
  });
})();
