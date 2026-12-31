// Autorem skryptu jest: SŁAWOMIR KOKŁOWSKI
// www.kurshtml.boo.pl
// Jeśli chcesz wykorzystać ten skrypt na swojej stronie, nie usuwaj tego komentarza!

function auto_iframe(margines)
{
   if (parent != self && document.body && (document.body.scrollHeight || document.body.offsetHeight))
   {
      if (isNaN(parseInt(margines))) margines = 0;

      var wysokosc = document.body.offsetHeight;
      if (wysokosc)
      {
        if (parent.document.getElementById)
        {
          parent.document.getElementById('autoiframe').height = wysokosc + margines;
          document.documentElement.style.overflow = 'hidden';
        }
      }
   }

  if (parent != self && document.body && (document.body.scrollWidth || document.body.offsetWidth))
  {
      if (isNaN(parseInt(margines))) margines = 0;

      var szerokosc = document.body.scrollWidth != undefined ? document.body.scrollWidth : document.body.offsetWidth;
      if (szerokosc)
      {
       if (parent.document.getElementById)
        {
          parent.document.getElementById('autoiframe').width = szerokosc + margines;
          document.documentElement.style.overflow = 'hidden';
        }
      }
   }
}

window.onload = auto_iframe;
