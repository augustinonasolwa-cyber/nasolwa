(function(){
  window.googleTranslateElementInit=function(){
    new google.translate.TranslateElement({pageLanguage:'en',includedLanguages:'en,sw',autoDisplay:false},'google_translate_element');
  };
  var holder=document.createElement('div');holder.id='google_translate_element';holder.style.display='none';document.body.appendChild(holder);
  var s=document.createElement('script');s.src='https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit';s.async=true;document.head.appendChild(s);
})();