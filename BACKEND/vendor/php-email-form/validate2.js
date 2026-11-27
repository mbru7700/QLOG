(function () {
    "use strict";
    let forms = document.querySelector(".php-email-form2");
    var bouton_submit = forms.Enregistrer;
    forms.addEventListener("submit", function (event) {
      event.preventDefault();
  
      let action = forms.getAttribute("action");
      if (!action) {
        displayError(forms, "The form action property is not set!");
        return;
      }
  
      forms.querySelector(".loading").style.display = "block";
      console.log(forms.querySelector(".loading"));
      forms.querySelector(".error-message").style.display = "none";
      forms.querySelector(".sent-message").style.display = "none";
      let formData = new FormData(forms);
      bouton_submit.setAttribute("disabled", "disabled");
      console.log(forms.Enregistrer);
  
      php_email_form_submit(forms, action, formData);
    });
  
    function php_email_form_submit(thisForm, action, formData) {
      fetch(action, {
        method: "POST",
        body: formData,
        headers: { "X-Requested-With": "XMLHttpRequest" },
      })
        .then((response) => {
          //pour inserer cote directeur 1 seul attributer
  
          if (response.ok) {
            return response.text();
          } else {
            throw new Error(
              `${response.status} ${response.statusText} ${response.url}`
            );
          }
        })
        .then((data) => {
          thisForm.querySelector(".loading").style.display = "none";
  
          // QUAND ON CLIQUE SUR ENREGISTRE ON REDIRIGE LA PERSONNE SUR LE FORMULAIRE
          //demande_aposa.php
  
          //pour inserer une tache cote ADMIN 1 SEUL RMO
          if (data.trim() == "OK") {
            document_fourni=true;
            console.log(document_fourni);

            bouton_submit.removeAttribute("disabled");
            thisForm.reset();
            thisForm.querySelector(".loading").style.display = "none";
            thisForm.querySelector(".sent-message").style.display = "block";
          } else {
            document_fourni=false;
            console.log(document_fourni);
            throw new Error(
              data ? data : "Echec du soumission du formulaire" + action
            );
          }
        })
        .catch((error) => {
          bouton_submit.removeAttribute("disabled");
          displayError(thisForm, error);
        });
    }
  
    function displayError(thisForm, error) {
      thisForm.querySelector(".loading").style.display = "none";
      thisForm.querySelector(".error-message").innerHTML = error;
      thisForm.querySelector(".error-message").style.display = "block";
    }
  })();
  