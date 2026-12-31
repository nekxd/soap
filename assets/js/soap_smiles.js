/* soap_smiles.js — общие смайлы чата для профилей/постов/комментариев */
(function(){
  window.SOAP_SMILE_SETS = [
{t:"Обычные",i:[[":)","smile.gif","Улыбка"],[":(","sad.gif","Грусть"],[";)","wink.gif","Подмигивание"],[":D","laugh.gif","Смех"],["8)","cool.gif","Крутой"],[":o","surprise.gif","Удивление"],[":@","angry.gif","Злость"],["<3","heart.gif","Сердце"]]},
{t:"ICQ",i:[["[icq_1]","icq_1.gif","ICQ 1"],["[icq_10]","icq_10.gif","ICQ 10"],["[icq_11]","icq_11.gif","ICQ 11"],["[icq_12]","icq_12.gif","ICQ 12"],["[icq_13]","icq_13.gif","ICQ 13"],["[icq_14]","icq_14.gif","ICQ 14"],["[icq_15]","icq_15.gif","ICQ 15"],["[icq_16]","icq_16.gif","ICQ 16"],["[icq_17]","icq_17.gif","ICQ 17"],["[icq_18]","icq_18.gif","ICQ 18"],["[icq_19]","icq_19.gif","ICQ 19"],["[icq_2]","icq_2.gif","ICQ 2"],["[icq_20]","icq_20.gif","ICQ 20"],["[icq_21]","icq_21.gif","ICQ 21"],["[icq_22]","icq_22.gif","ICQ 22"],["[icq_23]","icq_23.gif","ICQ 23"],["[icq_24]","icq_24.gif","ICQ 24"],["[icq_25]","icq_25.gif","ICQ 25"],["[icq_26]","icq_26.gif","ICQ 26"],["[icq_27]","icq_27.gif","ICQ 27"],["[icq_28]","icq_28.gif","ICQ 28"],["[icq_3]","icq_3.gif","ICQ 3"],["[icq_4]","icq_4.gif","ICQ 4"],["[icq_5]","icq_5.gif","ICQ 5"],["[icq_6]","icq_6.gif","ICQ 6"],["[icq_7]","icq_7.gif","ICQ 7"],["[icq_8]","icq_8.gif","ICQ 8"],["[icq_9]","icq_9.gif","ICQ 9"]]},
{t:"dmosk",i:[["[dmosk_100]","dmosk_100.gif","100"],["[dmosk_101]","dmosk_101.gif","101"],["[dmosk_102]","dmosk_102.gif","102"],["[dmosk_103]","dmosk_103.gif","103"],["[dmosk_74]","dmosk_74.gif","74"],["[dmosk_75]","dmosk_75.gif","75"],["[dmosk_76]","dmosk_76.gif","76"],["[dmosk_77]","dmosk_77.gif","77"],["[dmosk_78]","dmosk_78.gif","78"],["[dmosk_79]","dmosk_79.gif","79"],["[dmosk_80]","dmosk_80.gif","80"],["[dmosk_81]","dmosk_81.gif","81"],["[dmosk_82]","dmosk_82.gif","82"],["[dmosk_83]","dmosk_83.gif","83"],["[dmosk_84]","dmosk_84.gif","84"],["[dmosk_85]","dmosk_85.gif","85"],["[dmosk_86]","dmosk_86.gif","86"],["[dmosk_87]","dmosk_87.gif","87"],["[dmosk_88]","dmosk_88.gif","88"],["[dmosk_89]","dmosk_89.gif","89"],["[dmosk_90]","dmosk_90.gif","90"],["[dmosk_91]","dmosk_91.gif","91"],["[dmosk_92]","dmosk_92.gif","92"],["[dmosk_93]","dmosk_93.gif","93"],["[dmosk_94]","dmosk_94.gif","94"],["[dmosk_95]","dmosk_95.gif","95"],["[dmosk_96]","dmosk_96.gif","96"],["[dmosk_97]","dmosk_97.gif","97"],["[dmosk_98]","dmosk_98.gif","98"],["[dmosk_99]","dmosk_99.gif","99"]]},
{t:"Колобок",i:[["[other_bomb]","other_bomb.gif","bomb"],["[other_fie]","other_fie.gif","fie"],["[other_flood]","other_flood.gif","flood"],["[other_heart]","other_heart.gif","heart"],["[other_my_name_is_grisha]","other_my_name_is_grisha.gif","my name is grisha"],["[other_news_bomb]","other_news_bomb.gif","news bomb"],["[other_skull]","other_skull.gif","skull"],["[other_spam]","other_spam.gif","spam"],["[other_spam_en]","other_spam_en.gif","spam en"],["[other_spam_light]","other_spam_light.gif","spam light"],["[other_spam_light_en]","other_spam_light_en.gif","spam light en"]]},
{t:"Мини",i:[["[Cherna_mini_01]","Cherna_mini_01.gif","Cherna mini 01"],["[Cherna_mini_02]","Cherna_mini_02.gif","Cherna mini 02"],["[Cherna_mini_03]","Cherna_mini_03.gif","Cherna mini 03"],["[Laie_22mini]","Laie_22mini.gif","Laie 22mini"],["[Laie_23mini]","Laie_23mini.gif","Laie 23mini"],["[Laie_2mini]","Laie_2mini.gif","Laie 2mini"],["[Laie_32mini]","Laie_32mini.gif","Laie 32mini"],["[Laie_41mini]","Laie_41mini.gif","Laie 41mini"],["[Laie_53mini]","Laie_53mini.gif","Laie 53mini"],["[Laie_60Amini]","Laie_60Amini.gif","Laie 60Amini"],["[Laie_60Bmini]","Laie_60Bmini.gif","Laie 60Bmini"],["[Laie_63Amini]","Laie_63Amini.gif","Laie 63Amini"],["[Laie_63Bmini]","Laie_63Bmini.gif","Laie 63Bmini"],["[Laie_71mini]","Laie_71mini.gif","Laie 71mini"],["[Laie_76Bmini]","Laie_76Bmini.gif","Laie 76Bmini"],["[alyur_mini_01]","alyur_mini_01.gif","alyur mini 01"],["[alyur_mini_02]","alyur_mini_02.gif","alyur mini 02"],["[alyur_mini_03]","alyur_mini_03.gif","alyur mini 03"],["[connie_mini_alien]","connie_mini_alien.gif","connie mini alien"],["[connie_mini_angeldevil]","connie_mini_angeldevil.gif","connie mini angeldevil"],["[connie_mini_babyduck]","connie_mini_babyduck.gif","connie mini babyduck"],["[connie_mini_babyduckflly]","connie_mini_babyduckflly.gif","connie mini babyduckflly"],["[connie_mini_boybye]","connie_mini_boybye.gif","connie mini boybye"],["[connie_mini_boycleanglasses]","connie_mini_boycleanglasses.gif","connie mini boycleanglasses"],["[connie_mini_boycry]","connie_mini_boycry.gif","connie mini boycry"],["[connie_mini_boytongue]","connie_mini_boytongue.gif","connie mini boytongue"],["[connie_mini_boywinky]","connie_mini_boywinky.gif","connie mini boywinky"],["[connie_mini_buck]","connie_mini_buck.gif","connie mini buck"],["[connie_mini_bump]","connie_mini_bump.gif","connie mini bump"],["[connie_mini_byebye]","connie_mini_byebye.gif","connie mini byebye"],["[connie_mini_caveman-1]","connie_mini_caveman-1.gif","connie mini caveman 1"],["[connie_mini_caveman-2]","connie_mini_caveman-2.gif","connie mini caveman 2"],["[connie_mini_clownballoon]","connie_mini_clownballoon.gif","connie mini clownballoon"],["[connie_mini_cool]","connie_mini_cool.gif","connie mini cool"],["[connie_mini_cry]","connie_mini_cry.gif","connie mini cry"],["[connie_mini_dance-1]","connie_mini_dance-1.gif","connie mini dance 1"],["[connie_mini_dance-2]","connie_mini_dance-2.gif","connie mini dance 2"],["[connie_mini_eatbug]","connie_mini_eatbug.gif","connie mini eatbug"],["[connie_mini_eatfishy]","connie_mini_eatfishy.gif","connie mini eatfishy"],["[connie_mini_foxvsie]","connie_mini_foxvsie.gif","connie mini foxvsie"],["[connie_mini_friends]","connie_mini_friends.gif","connie mini friends"],["[connie_mini_girl_smelly]","connie_mini_girl_smelly.gif","connie mini girl smelly"],["[connie_mini_girlbyebye]","connie_mini_girlbyebye.gif","connie mini girlbyebye"],["[connie_mini_girlcleanglasses]","connie_mini_girlcleanglasses.gif","connie mini girlcleanglasses"],["[connie_mini_girlcrazyeyes]","connie_mini_girlcrazyeyes.gif","connie mini girlcrazyeyes"],["[connie_mini_girlcry]","connie_mini_girlcry.gif","connie mini girlcry"],["[connie_mini_girlcry2]","connie_mini_girlcry2.gif","connie mini girlcry2"],["[connie_mini_girlsmile-2]","connie_mini_girlsmile-2.gif","connie mini girlsmile 2"],["[connie_mini_girlsnore]","connie_mini_girlsnore.gif","connie mini girlsnore"],["[connie_mini_girlspin]","connie_mini_girlspin.gif","connie mini girlspin"],["[connie_mini_girltapfingers]","connie_mini_girltapfingers.gif","connie mini girltapfingers"],["[connie_mini_girltongue]","connie_mini_girltongue.gif","connie mini girltongue"],["[connie_mini_girlwinky]","connie_mini_girlwinky.gif","connie mini girlwinky"],["[connie_mini_glasses]","connie_mini_glasses.gif","connie mini glasses"],["[connie_mini_goof]","connie_mini_goof.gif","connie mini goof"],["[connie_mini_hearspeaksee]","connie_mini_hearspeaksee.gif","connie mini hearspeaksee"],["[connie_mini_hotairballoonmini]","connie_mini_hotairballoonmini.gif","connie mini hotairballoonmini"],["[connie_mini_huh]","connie_mini_huh.gif","connie mini huh"],["[connie_mini_itsabird]","connie_mini_itsabird.gif","connie mini itsabird"],["[connie_mini_jackinabox]","connie_mini_jackinabox.gif","connie mini jackinabox"],["[connie_mini_jumpbed]","connie_mini_jumpbed.gif","connie mini jumpbed"],["[connie_mini_kilroy]","connie_mini_kilroy.gif","connie mini kilroy"],["[connie_mini_kitty]","connie_mini_kitty.gif","connie mini kitty"],["[connie_mini_lalalalala]","connie_mini_lalalalala.gif","connie mini lalalalala"],["[connie_mini_lick_envelope]","connie_mini_lick_envelope.gif","connie mini lick envelope"],["[connie_mini_lipsrsealed]","connie_mini_lipsrsealed.gif","connie mini lipsrsealed"],["[connie_mini_magnify]","connie_mini_magnify.gif","connie mini magnify"],["[connie_mini_mexican]","connie_mini_mexican.gif","connie mini mexican"],["[connie_mini_oldman]","connie_mini_oldman.gif","connie mini oldman"],["[connie_mini_onladder-1]","connie_mini_onladder-1.gif","connie mini onladder 1"],["[connie_mini_paranoid]","connie_mini_paranoid.gif","connie mini paranoid"],["[connie_mini_pray]","connie_mini_pray.gif","connie mini pray"],["[connie_mini_pullpigtails]","connie_mini_pullpigtails.gif","connie mini pullpigtails"],["[connie_mini_pulltongue]","connie_mini_pulltongue.gif","connie mini pulltongue"],["[connie_mini_red-X]","connie_mini_red-X.gif","connie mini red X"],["[connie_mini_rofl]","connie_mini_rofl.gif","connie mini rofl"],["[connie_mini_runner]","connie_mini_runner.gif","connie mini runner"],["[connie_mini_sad]","connie_mini_sad.gif","connie mini sad"],["[connie_mini_sailboat]","connie_mini_sailboat.gif","connie mini sailboat"],["[connie_mini_search_sky]","connie_mini_search_sky.gif","connie mini search sky"],["[connie_mini_smelly]","connie_mini_smelly.gif","connie mini smelly"],["[connie_mini_smiley]","connie_mini_smiley.gif","connie mini smiley"],["[connie_mini_snore]","connie_mini_snore.gif","connie mini snore"],["[connie_mini_spin]","connie_mini_spin.gif","connie mini spin"],["[connie_mini_spraypaint]","connie_mini_spraypaint.gif","connie mini spraypaint"],["[connie_mini_swatbug]","connie_mini_swatbug.gif","connie mini swatbug"],["[connie_mini_tapfingers]","connie_mini_tapfingers.gif","connie mini tapfingers"],["[connie_mini_teeth]","connie_mini_teeth.gif","connie mini teeth"],["[connie_mini_tongue]","connie_mini_tongue.gif","connie mini tongue"],["[connie_mini_tugofwar]","connie_mini_tugofwar.gif","connie mini tugofwar"],["[connie_mini_undecided]","connie_mini_undecided.gif","connie mini undecided"],["[connie_mini_wackyminigirl]","connie_mini_wackyminigirl.gif","connie mini wackyminigirl"],["[connie_mini_wink]","connie_mini_wink.gif","connie mini wink"],["[connie_mini_wipetears]","connie_mini_wipetears.gif","connie mini wipetears"],["[connie_mini_worrier]","connie_mini_worrier.gif","connie mini worrier"],["[connie_mini_yammer]","connie_mini_yammer.gif","connie mini yammer"],["[connie_smash]","connie_smash.gif","connie smash"],["[connie_smileysmasher]","connie_smileysmasher.gif","connie smileysmasher"],["[snoozer_disobedient_mini]","snoozer_disobedient_mini.gif","snoozer disobedient mini"],["[snoozer_koo-koo_mini]","snoozer_koo-koo_mini.gif","snoozer koo koo mini"],["[snoozer_medal_mini]","snoozer_medal_mini.gif","snoozer medal mini"]]},
{t:"Phil",i:[["[phil_01]","phil_01.gif","Phil 01"],["[phil_02]","phil_02.gif","Phil 02"],["[phil_03]","phil_03.gif","Phil 03"],["[phil_04]","phil_04.gif","Phil 04"],["[phil_05]","phil_05.gif","Phil 05"],["[phil_06]","phil_06.gif","Phil 06"],["[phil_07]","phil_07.gif","Phil 07"],["[phil_08]","phil_08.gif","Phil 08"],["[phil_09]","phil_09.gif","Phil 09"],["[phil_10]","phil_10.gif","Phil 10"],["[phil_11]","phil_11.gif","Phil 11"],["[phil_12]","phil_12.gif","Phil 12"],["[phil_13]","phil_13.gif","Phil 13"],["[phil_14]","phil_14.gif","Phil 14"],["[phil_15]","phil_15.gif","Phil 15"],["[phil_16]","phil_16.gif","Phil 16"],["[phil_17]","phil_17.gif","Phil 17"],["[phil_18]","phil_18.gif","Phil 18"],["[phil_19]","phil_19.gif","Phil 19"],["[phil_20]","phil_20.gif","Phil 20"],["[phil_21]","phil_21.gif","Phil 21"],["[phil_22]","phil_22.gif","Phil 22"],["[phil_23]","phil_23.gif","Phil 23"],["[phil_24]","phil_24.gif","Phil 24"],["[phil_25]","phil_25.gif","Phil 25"],["[phil_26]","phil_26.gif","Phil 26"],["[phil_27]","phil_27.gif","Phil 27"],["[phil_28]","phil_28.gif","Phil 28"],["[phil_29]","phil_29.gif","Phil 29"],["[phil_30]","phil_30.gif","Phil 30"],["[phil_31]","phil_31.gif","Phil 31"],["[phil_32]","phil_32.gif","Phil 32"],["[phil_33]","phil_33.gif","Phil 33"],["[phil_34]","phil_34.gif","Phil 34"],["[phil_35]","phil_35.gif","Phil 35"],["[phil_36]","phil_36.gif","Phil 36"],["[phil_37]","phil_37.gif","Phil 37"],["[phil_38]","phil_38.gif","Phil 38"],["[phil_39]","phil_39.gif","Phil 39"],["[phil_40]","phil_40.gif","Phil 40"],["[phil_41]","phil_41.gif","Phil 41"],["[phil_42]","phil_42.gif","Phil 42"],["[phil_43]","phil_43.gif","Phil 43"],["[phil_44]","phil_44.gif","Phil 44"],["[phil_45]","phil_45.gif","Phil 45"]]}
];
  function esc(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  var map = {};
  for (var a=0;a<SOAP_SMILE_SETS.length;a++){
    var items = SOAP_SMILE_SETS[a].i;
    for (var b=0;b<items.length;b++) map[esc(items[b][0])] = {f:items[b][1], r:items[b][0]};
  }
  function escapeRe(s){ return String(s).replace(/[.*+?^${}()|[\]\\]/g,'\\$&'); }
  var keys = [];
  for (var k in map) if (map.hasOwnProperty(k)) keys.push(k);
  keys.sort(function(x,y){ return y.length - x.length; });
  var re = null;
  if (keys.length) {
    var parts = [];
    for (var i=0;i<keys.length;i++) parts.push(escapeRe(keys[i]));
    re = new RegExp('(' + parts.join('|') + ')', 'g');
  }
  function linkify(s){
    return s.replace(/(https?:\/\/[^\s<]+)/g, function(u){
      var trail=''; var mm=u.match(/[.,;:!?)]+$/);
      if (mm) { trail=mm[0]; u=u.substring(0,u.length-trail.length); }
      return '<a href="'+u+'" target="_blank" rel="noopener noreferrer">'+u+'</a>'+trail;
    });
  }
  window.soapEsc = esc;
  window.soapFormatText = function(raw){
    var s = esc(raw);
    s = linkify(s);
    if (re) {
      re.lastIndex = 0;
      s = s.replace(re, function(m){
        var e = map[m]; if (!e) return m;
        return '<img class="em" src="assets/img/chat/' + e.f + '" alt="' + esc(e.r) + '" title="' + esc(e.r) + '" />';
      });
    }
    return s;
  };
  window.soapInsertSmileCode = function(targetId, code){
    var t = document.getElementById(targetId); if (!t || !code) return;
    var v = String(t.value || '');
    t.value = v + (v && !/\s$/.test(v) ? ' ' : '') + code + ' ';
    try { t.focus(); } catch(e) {}
  };
  window.soapBuildSmilePicker = function(container, target, startTab){
    if (!container) return;
    if (typeof target === 'string') target = document.getElementById(target);
    var targetId = target ? target.id : '';
    if (!targetId) return;
    var tab = startTab || 0;
    function render(){
      var h = '<div class="smiles-tabs">';
      for (var i=0;i<SOAP_SMILE_SETS.length;i++) h += '<a href="#" data-i="'+i+'"'+(i===tab?' class="on"':'')+'>'+esc(SOAP_SMILE_SETS[i].t)+'</a>';
      h += '</div><div class="smiles-grid">';
      var items = SOAP_SMILE_SETS[tab].i;
      for (var j=0;j<items.length;j++) {
        h += '<img src="assets/img/chat/' + items[j][1] + '" alt="' + esc(items[j][0]) + '" title="' + esc(items[j][2] || items[j][0]) + '" data-c="' + esc(items[j][0]) + '" />';
      }
      h += '</div>';
      container.innerHTML = h;
    }
    container.onclick = function(ev){
      ev = ev || window.event;
      var el = ev.target || ev.srcElement;
      if (!el) return;
      var tn = String(el.tagName || '').toUpperCase();
      if (tn === 'A' && el.getAttribute('data-i') !== null) {
        tab = parseInt(el.getAttribute('data-i'),10) || 0;
        render();
        if (ev.preventDefault) ev.preventDefault();
        return false;
      }
      if (tn === 'IMG' && el.getAttribute('data-c')) {
        soapInsertSmileCode(targetId, el.getAttribute('data-c'));
        if (ev.preventDefault) ev.preventDefault();
        return false;
      }
    };
    render();
  };
})();
