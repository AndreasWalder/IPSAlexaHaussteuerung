"""Generate three static APL widget packages. No credentials or device data."""
import json
from pathlib import Path
ROOT=Path(__file__).parent/'skill-package'/'dataStorePackages'
BG='#141D29'; PANEL='#243448'; ACCENT='#287D78'; TEXT='#FFFFFF'; SUB='#B8C6D8'
FLOORS=['Obergeschoss','Erdgeschoss','Keller','Ganzes Haus']
def t(value,size=16,color=TEXT,**kw):
    return {'type':'Text','text':value,'fontSize':size,'color':color,'maxLines':1,**kw}
def button(label,args,enabled='true',mode='INLINE',width='58dp',color=ACCENT):
    return {'type':'TouchWrapper','width':width,'height':'${viewport.height < 330 ? 34 : 40}','disabled':'${!('+enabled+')}',
            'accessibilityLabel':label,'onPress':{'type':'SendEvent','arguments':args,'flags':{'interactionMode':mode}},
            'item':{'type':'Frame','height':'100%','width':'100%','backgroundColor':'${('+enabled+") ? '"+color+"' : '#394756'}",
                    'borderRadius':'9dp','item':t(label,16,TEXT,textAlign='center',textAlignVertical='center',height='100%')}}
def dp(expr):
    return '${'+expr+'}'

def blinds_doc():
    # WIDGET_M ranges from 134x222 to 425x711dp. Size every element against the
    # actual viewport, instead of relying on intrinsic Text / Frame width.
    bg='#101923'; card='#1D2B38'; line='#334957'; muted='#9EADBC'
    w='viewport.width'; h='viewport.height'
    narrow=w+' < 220'
    font=lambda small,medium,large: dp(narrow+' ? '+str(small)+' : ('+w+' < 320 ? '+str(medium)+' : '+str(large)+')')
    heading=font(14,20,27); rowfont=font(10,15,18); subfont=font(8,11,14); btnfont=font(10,14,18)
    # 0.92w root content, 0.88w usable card content after inside margins.
    def button2(label,args,enabled,background,width,height,active='false',active_color=None,accessibility=None):
        active_color=active_color or background
        return {'type':'TouchWrapper','width':width,'height':height,'disabled':dp('!('+enabled+')'),
                'accessibilityLabel':accessibility or (label if not label.startswith('${') else 'Schaltfläche'),
                'onPress':{'type':'SendEvent','arguments':args,'flags':{'interactionMode':'STANDARD' if args[-1]=='pair' else 'INLINE'}},
                'item':{'type':'Frame','height':'100%','width':'100%','borderRadius':dp(w+' * 0.025'),
                        'borderWidth':'1dp','borderColor':dp("("+active+") ? '"+active_color+"' : '#344A5A'"),
                        'backgroundColor':dp("("+active+") ? '"+active_color+"' : (("+enabled+") ? '"+background+"' : '#293B49')"),
                        'item':t(label,btnfont,dp("("+enabled+" || "+active+") ? '#FFFFFF' : '#A8B6C5'"),
                                 width='100%',height='100%',fontWeight=500,textAlign='center',textAlignVertical='center')}}
    def styled_card(height,items,direction='row',**fields):
        return {'type':'Frame','width':'100%','height':height,'backgroundColor':card,
                'borderRadius':dp(w+' * 0.034'),'borderWidth':'1dp','borderColor':line,
                'item':{'type':'Container','width':'100%','height':'100%','direction':direction,
                        'paddingLeft':dp(w+' * 0.019'),'paddingRight':dp(w+' * 0.019'),
                        'justifyContent':'center','alignItems':'center','items':items,**fields}}
    # All navigation is local, using live object bindings and fixed slots.
    # No skill launch or network roundtrip is needed to choose a floor/room/page.
    def local(value,prop):
        return {'type':'SetValue','componentId':'blindNavigation','property':prop,'value':value}
    def nav(label,commands,enabled,width,height,accessibility):
        out=button2(label,['iahWidgetV1','blinds','pair'],enabled,'#304B5B',width,height,accessibility=accessibility)
        out['onPress']={'type':'Sequential','commands':commands}
        return out
    def go(value):
        return [local(0,'Offset'),local(value,'PageKey')]
    detail='state && state.enabled && state.details && state.details[PageKey]'
    page='state.details[PageKey]'
    back=nav('‹',go(dp(detail+" ? "+page+".parent : 'home'")),'true',dp(w+' * 0.13'),dp(h+' * 0.080'),'Zurück')
    back['display']=dp("PageKey == 'home' ? 'none' : 'normal'")
    header={'type':'Container','width':'100%','height':dp(h+' * 0.095'),'direction':'row','alignItems':'center','justifyContent':'spaceBetween','items':[
        back,
        t(dp("PageKey == 'home' ? 'Jalousien' : ("+detail+" ? "+page+".title : 'Jalousien')"),heading,
          width=dp(w+" * (PageKey == 'home' ? 0.70 : 0.58)"),height='100%',textAlignVertical='center',fontWeight='bold'),
        button2('↻',['iahWidgetV1','blinds','pair'],'true','#304B5B',dp(w+' * 0.15'),dp(h+' * 0.080'))]}
    mode='state && state.enabled && state.mode'
    active_day=mode+" && state.mode.status == 'day'"
    active_night=mode+" && state.mode.status == 'night'"
    mode_title=t(dp(active_day+" ? 'Hausmodus · Tag' : ("+active_night+" ? 'Hausmodus · Nacht' : 'Hausmodus · unbekannt')"),
        rowfont,dp(active_day+" ? '#FFD58C' : ("+active_night+" ? '#B6C9FF' : '#CBD5E1')"),
        width='100%',height=dp(h+' * 0.056'),fontWeight='bold',textAlignVertical='center')
    mode_controls={'type':'Container','direction':'row','width':'100%','height':dp(h+' * 0.109'),'justifyContent':'spaceBetween','alignItems':'center','items':[]}
    for idx,(label,active,base,accent) in enumerate([('☀ Tag',active_day,'#775324','#8C641C'),('☾ Nacht',active_night,'#334E80','#4863A8')]):
        mode_controls['items'].append(button2(label,['iahWidgetV1','blinds','rule','MODE',idx,'${state.mode.hash'+str(idx)+'}'],
            mode+' && state.actions && state.mode.action'+str(idx),base,dp(w+' * 0.425'),dp(h+' * 0.10'),active,accent))
    mode_card=styled_card(dp(h+' * 0.196'),[mode_title,mode_controls],direction='column',alignItems='stretch')
    home=[mode_card]
    # Keep wire indices [OG, EG, KG, ALL] for old installed widget versions.
    for n,floor,abbr,code in [(0,'Obergeschoss','OG','OG'),(1,'Erdgeschoss','EG','EG'),(3,'Ganzes Haus','Haus','ALL')]:
        path='state.rows['+str(n)+']'
        exists='state && state.enabled && '+path
        label=t(dp(w+" < 300 ? '"+abbr+"' : '"+floor+"'"),rowfont,fontWeight='bold',width='100%')
        # Fit compact status for the two smallest profiles; the underlying
        # snapshot is never replaced with an assumed open/closed state.
        status=t(dp(exists+" ? "+path+".status : 'Keine Daten'"),subfont,muted,
                 width='100%',maxLines=2)
        left={'type':'Container','width':dp(w+' * 0.365'),'height':'100%','justifyContent':'center','items':[label,status]}
        if code!='ALL':
            # Only the label opens the detail page; arrow buttons still actuate the floor.
            left['items'][0]['text']=dp(w+" < 300 ? '"+abbr+" ›' : '"+floor+" ›'")
            left={'type':'TouchWrapper','width':dp(w+' * 0.365'),'height':'100%',
                  'accessibilityLabel':floor+' Räume öffnen',
                  'disabled':dp("!(state && state.enabled && state.details && state.details['"+code+"'])"),
                  'onPress':{'type':'Sequential','commands':go(code)},'item':left}
        cells=[left]
        for idx,(label,compact,color,description) in enumerate([
                ('↑ Auf','↑','#18695E','Öffnen'),('↓ Zu','↓','#395772','Schließen'),('☀','☀','#865C23','Beschatten')]):
            caption=dp(w+" < 300 ? '"+compact+"' : '"+label+"'") if idx<2 else dp(w+" >= 600 ? '☀ Schatten' : '☀'")
            cells.append(button2(caption,['iahWidgetV1','blinds','rule',code,idx,'${'+path+'.hash'+str(idx)+'}'],
                exists+' && state.actions && '+path+'.action'+str(idx),color,dp(w+' * 0.158'),dp(h+' * 0.101'),
                accessibility=floor+' · '+description))
        home.append(styled_card(dp(h+' * 0.185'),cells,justifyContent='spaceBetween'))
    footer=t(dp("state && state.updated ? (state.enabled ? 'Stand '+state.updated : 'Widget deaktiviert') : 'Echo in Symcon freigeben'"),
             subfont,muted,width='100%',height=dp(h+' * 0.052'),textAlign='center',textAlignVertical='center')
    # APL component inflation stays fixed: three rows are live-bound to the
    # selected stable room key and offset; unoccupied slots never intercept touch.
    detail_items=[]
    for n in range(3):
        path=page+'.rows[Offset + '+str(n)+']'
        exists=detail+' && '+path
        row_title=t(dp(exists+" ? "+path+".title : ''"),rowfont,width=dp(w+' * 0.72'),fontWeight='bold',maxLines=1)
        next_btn=nav('›',go(dp(path+'.next')),exists+' && '+path+".next != ''",dp(w+' * 0.13'),dp(h+' * 0.055'),'Raum öffnen')
        next_btn['display']=dp(exists+' && '+path+".next != '' ? 'normal' : 'none'")
        top={'type':'Container','direction':'row','width':'100%','height':dp(h+' * 0.058'),'alignItems':'center','justifyContent':'spaceBetween','items':[row_title,next_btn]}
        status=t(dp(exists+" ? "+path+".status : ''"),subfont,muted,width='100%',height=dp(h+' * 0.047'))
        buttons={'type':'Container','width':'100%','height':dp(h+' * 0.091'),'direction':'row','justifyContent':'spaceBetween','items':[]}
        for idx,label,col,desc in [(0,'↑ Auf','#18695E','Öffnen'),(1,'↓ Zu','#395772','Schließen'),(2,'☀','#865C23','Beschatten')]:
            caption=dp(w+" < 260 ? '"+label.split()[0]+"' : '"+label+"'")
            buttons['items'].append(button2(caption,['iahWidgetV1','blinds','rule',dp(path+'.floor'),idx,dp(path+'.hash'+str(idx))],
                 exists+' && state.actions && '+path+'.action'+str(idx),col,dp(w+' * 0.28'),dp(h+' * 0.087'),accessibility=desc))
        frame=styled_card(dp(h+' * 0.225'),[top,status,buttons],direction='column',alignItems='stretch')
        frame['display']=dp(exists+" ? 'normal' : 'none'")
        detail_items.append(frame)
    empty=t(dp(detail+" && "+page+".rows.length > Offset ? '' : 'Keine Jalousien vorhanden'"),rowfont,muted,textAlign='center',width='100%',height=dp(h+' * 0.225'))
    empty['display']=dp(detail+" && "+page+".rows.length > Offset ? 'none' : 'normal'")
    pagination={'type':'Container','direction':'row','width':'100%','height':dp(h+' * 0.08'),'justifyContent':'spaceBetween','alignItems':'center','items':[
        nav('‹',[local(dp('Offset - 3'),'Offset')],detail+' && Offset > 0',dp(w+' * 0.18'),dp(h+' * 0.073'),'Vorherige Seite'),
        t(dp(detail+" && "+page+".rows.length > 0 ? (Math.floor(Offset / 3) + 1) + ' / ' + Math.ceil("+page+".rows.length / 3) : '–'"),subfont,muted),
        nav('›',[local(dp('Offset + 3'),'Offset')],detail+' && Offset + 3 < '+page+'.rows.length',dp(w+' * 0.18'),dp(h+' * 0.073'),'Nächste Seite')]}
    pagination['display']=dp(detail+' && ('+page+".rows.length > 3 || Offset > 0) ? 'normal' : 'none'")
    for group in [home,detail_items]:
        for item in group[1:]:item['spacing']=dp(h+' * 0.012')
    items=[header,
        {'type':'Container','width':'100%','height':dp(h+' * 0.80'),'display':dp("PageKey == 'home' ? 'normal' : 'none'"),'items':home},
        {'type':'Container','width':'100%','height':dp(h+' * 0.80'),'display':dp("PageKey != 'home' ? 'normal' : 'none'"),'items':[empty,*detail_items,pagination]},
        footer]
    return {'type':'APL','version':'1.9','theme':'dark','extensions':[{'name':'DataStore','uri':'alexaext:datastore:10'}],
       'settings':{'DataStore':{'dataBindings':[{'namespace':'iah.home.widgets','key':'blinds','dataBindingName':'state','dataType':'OBJECT'}]}},
       'mainTemplate':{'parameters':[],'items':[{'type':'Frame','width':'100vw','height':'100vh','backgroundColor':bg,
          'item':{'type':'Container','id':'blindNavigation','bind':[{'name':'PageKey','type':'string','value':'home'},{'name':'Offset','type':'number','value':0}],'paddingLeft':dp(w+' * 0.04'),'paddingRight':dp(w+' * 0.04'),
                  'paddingTop':dp(h+' * 0.018'),'paddingBottom':dp(h+' * 0.018'),
                  'height':'100%','width':'100%','items':items}}]}}

def doc(kind,title):
    if kind=='blinds':return blinds_doc()
    header={'type':'Container','direction':'row','alignItems':'center','items':[
        t(title,'${viewport.width < 300 ? 19 : 23}',fontWeight='bold',grow=1),
        button('↻',['iahWidgetV1',kind,'pair'],mode='STANDARD',width='42dp',color=PANEL)]}
    footer=t("${state && state.updated ? 'Stand '+state.updated : 'Echo in Symcon freigeben'}",12,SUB)
    items=[header]
    if kind!='music':
        # Array inflation is deliberately avoided: fixed slots bind to the live OBJECT.
        for n,floor in enumerate(FLOORS):
            path='state.rows['+str(n)+']'
            cells=[{'type':'Container','grow':1,'items':[t(floor,16,fontWeight='bold'),
                     t('${state && state.enabled && '+path+' ? '+path+".status : 'Keine Daten'}",12,SUB)]}]
            for idx,label in enumerate(['Auf','Zu'] if kind=='blinds' else ['Ein','Aus']):
                cells.append(button(label,['iahWidgetV1',kind,'rule',['OG','EG','KG','ALL'][n],idx,'${'+path+'.hash'+str(idx)+'}'],
                    'state && state.enabled && state.actions && '+path+' && '+path+'.action'+str(idx),
                    width='${viewport.width < 300 ? 48 : 56}',color='#287D78' if idx==0 else '#48637A'))
            items.append({'type':'Frame','backgroundColor':PANEL,'borderRadius':'10dp',
                'item':{'type':'Container','direction':'row','alignItems':'center','padding':'6dp','items':cells}})
    else:
        items += [
            {'type':'Frame','backgroundColor':PANEL,'borderRadius':'12dp','item':{'type':'Container','padding':'12dp','items':[
                t("${state && state.title ? state.title : 'Hausmusik'}",21,fontWeight='bold',maxLines=2),
                t("${state && state.artist ? state.artist : ''}",15,SUB),
                t("${state && state.status ? state.status : 'Echo in Symcon freigeben'}",14,ACCENT)]}},
        ]
        enable='state && state.enabled && state.actions && state.musicEnabled'
        items.append({'type':'Container','direction':'row','justifyContent':'spaceBetween','items':[
            button('«',['iahWidgetV1','music','previous'],enable+' && state.hasTrack','STANDARD','48dp',PANEL),
            button('Pause',['iahWidgetV1','music','pause'],enable+' && state.playing','STANDARD','64dp'),
            button('Play',['iahWidgetV1','music','resume'],enable+' && state.hasTrack && !state.playing','STANDARD','58dp'),
            button('»',['iahWidgetV1','music','next'],enable+' && state.hasTrack','STANDARD','48dp',PANEL)]})
        items.append(button('Bibliothek öffnen',['iahWidgetV1','music','open'],enable,'STANDARD','100%',PANEL))
    items.append(footer)
    for i in items[1:]:i['spacing']='${viewport.height < 330 ? 3 : 7}'
    return {'type':'APL','version':'1.9','theme':'dark','extensions':[{'name':'DataStore','uri':'alexaext:datastore:10'}],
       'settings':{'DataStore':{'dataBindings':[{'namespace':'iah.home.widgets','key':kind,'dataBindingName':'state','dataType':'OBJECT'}]}},
       'mainTemplate':{'parameters':[],'items':[{'type':'Frame','width':'100vw','height':'100vh','backgroundColor':BG,
          'item':{'type':'Container','padding':'10dp','height':'100%','width':'100%','items':items}}]}}
def write(path,content):
    path.parent.mkdir(parents=True,exist_ok=True)
    path.write_text(json.dumps(content,ensure_ascii=False,indent=2)+'\n')
def main():
    for package,kind,title in [('IAHJalousien','blinds','Jalousien'),('IAHLicht','lights','Licht'),('IAHHausmusik','music','Hausmusik')]:
        root=ROOT/package
        write(root/'documents/document.json',doc(kind,title))
        write(root/'datasources/default.json',{})
        write(root/'presentations/default.tpl',{'type':'APL_PRESENTATION','documentUrl':'documents/document.json','datasourceUrl':'datasources/default.json'})
        write(root/'manifest.json',{'packageVersion':'1.0','packageType':'APL_PACKAGE',
            'publishingInformation':{'schemaVersion':'1.0','locales':{'de-DE':[{'targetViewport':'WIDGET_M','metadata':{
                'name':title,'description':'IP-Symcon Haussteuerung – '+title,'keywords':['Haussteuerung',title],
                'iconUri':'https://d3ozx4qyxcxwzd.cloudfront.net/default_icon.png',
                'previews':['https://d3ozx4qyxcxwzd.cloudfront.net/default_preview.png']}}]}},
            'manifest':{'id':package,'version':'1.5.0' if kind=='blinds' else '1.1.0','installStateChanges':'INFORM','updateStateChanges':'INFORM',
                'presentationDefinitions':[{'url':'presentations/default.tpl'}],'appliesTo':"${viewport.mode == 'HUB'}"}})
if __name__=='__main__':main()
