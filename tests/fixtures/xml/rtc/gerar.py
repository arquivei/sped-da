#!/usr/bin/env python3
"""Gera os XMLs ficticios de NF-e com IBS, CBS e IS usados nos testes do DANFE.

Todos os dados cadastrais sao ficticios: o repositorio e publico.
Rodar a partir da raiz do repositorio: python3 tests/fixtures/xml/rtc/gerar.py
"""
import os

DIR = os.path.dirname(os.path.abspath(__file__))


def chave(dh_emi, nnf):
    base = '35' + dh_emi[2:4] + dh_emi[5:7] + '99999999000191' + '55' + '002' + '%09d' % nnf + '1' + '12345678'
    pesos, soma = [2, 3, 4, 5, 6, 7, 8, 9], 0
    for i, d in enumerate(reversed(base)):
        soma += int(d) * pesos[i % 8]
    resto = soma % 11
    dv = 0 if resto < 2 else 11 - resto
    return base + str(dv)


def icms00(vbc, picms, vicms):
    return ('<ICMS><ICMS00><orig>0</orig><CST>00</CST><modBC>3</modBC><vBC>%s</vBC>'
            '<pICMS>%s</pICMS><vICMS>%s</vICMS></ICMS00></ICMS>' % (vbc, picms, vicms))


def ibscbs(vbc, p_uf, v_uf, p_mun, v_mun, p_cbs, v_cbs, cst='000', cclass='000001'):
    v_ibs = '%.2f' % (float(v_uf) + float(v_mun))
    return ('<IBSCBS><CST>%s</CST><cClassTrib>%s</cClassTrib><gIBSCBS><vBC>%s</vBC>'
            '<gIBSUF><pIBSUF>%s</pIBSUF><vIBSUF>%s</vIBSUF></gIBSUF>'
            '<gIBSMun><pIBSMun>%s</pIBSMun><vIBSMun>%s</vIBSMun></gIBSMun>'
            '<vIBS>%s</vIBS><gCBS><pCBS>%s</pCBS><vCBS>%s</vCBS></gCBS></gIBSCBS></IBSCBS>'
            % (cst, cclass, vbc, p_uf, v_uf, p_mun, v_mun, v_ibs, p_cbs, v_cbs))


def det(n, q_com, v_un, v_prod, impostos, v_item=None, v_frete=None, v_desc=None, u_com='UN'):
    extras = ''
    if v_frete is not None:
        extras += '<vFrete>%s</vFrete>' % v_frete
    if v_desc is not None:
        extras += '<vDesc>%s</vDesc>' % v_desc
    item = '' if v_item is None else '<vItem>%s</vItem>' % v_item
    return ('<det nItem="%d"><prod><cProd>PROD-%03d</cProd><cEAN>SEM GTIN</cEAN>'
            '<xProd>PRODUTO FICTICIO %d</xProd><NCM>65050019</NCM><CFOP>6102</CFOP>'
            '<uCom>%s</uCom><qCom>%s</qCom><vUnCom>%s</vUnCom><vProd>%s</vProd>'
            '<cEANTrib>SEM GTIN</cEANTrib><uTrib>%s</uTrib><qTrib>%s</qTrib><vUnTrib>%s</vUnTrib>'
            '%s<indTot>1</indTot></prod><imposto>%s'
            '<PIS><PISNT><CST>07</CST></PISNT></PIS><COFINS><COFINSNT><CST>07</CST></COFINSNT></COFINS>'
            '</imposto>%s</det>'
            % (n, n, n, u_com, q_com, v_un, v_prod, u_com, q_com, v_un, extras, impostos, item))


def nfe(nnf, dh_emi, dets, icms_tot, ibscbs_tot=None, is_tot=None, v_nf_tot=None):
    ch = chave(dh_emi, nnf)
    tot = ['<vBC>%s</vBC>' % icms_tot.get('vBC', '0.00'), '<vICMS>%s</vICMS>' % icms_tot.get('vICMS', '0.00')]
    for tag in ['vICMSDeson', 'vFCP', 'vBCST', 'vST', 'vFCPST', 'vFCPSTRet']:
        tot.append('<%s>0.00</%s>' % (tag, tag))
    for tag in ['vProd', 'vFrete', 'vSeg', 'vDesc', 'vII', 'vIPI', 'vIPIDevol', 'vPIS', 'vCOFINS', 'vOutro', 'vNF']:
        tot.append('<%s>%s</%s>' % (tag, icms_tot.get(tag, '0.00'), tag))
    total = '<ICMSTot>%s</ICMSTot>' % ''.join(tot)
    if is_tot is not None:
        total += '<ISTot><vIS>%s</vIS></ISTot>' % is_tot
    if ibscbs_tot is not None:
        total += '<IBSCBSTot>%s</IBSCBSTot>' % ibscbs_tot
    if v_nf_tot is not None:
        total += '<vNFTot>%s</vNFTot>' % v_nf_tot
    v_pag = v_nf_tot if v_nf_tot is not None else icms_tot['vNF']
    return ('<?xml version="1.0" encoding="UTF-8"?>\n'
            '<nfeProc versao="4.00" xmlns="http://www.portalfiscal.inf.br/nfe">'
            '<NFe xmlns="http://www.portalfiscal.inf.br/nfe"><infNFe Id="NFe%s" versao="4.00">'
            '<ide><cUF>35</cUF><cNF>12345678</cNF><natOp>VENDA DE MERCADORIA</natOp><mod>55</mod>'
            '<serie>2</serie><nNF>%d</nNF><dhEmi>%s</dhEmi><dhSaiEnt>%s</dhSaiEnt><tpNF>1</tpNF>'
            '<idDest>2</idDest><cMunFG>3550308</cMunFG><tpImp>1</tpImp><tpEmis>1</tpEmis><cDV>%s</cDV>'
            '<tpAmb>2</tpAmb><finNFe>1</finNFe><indFinal>1</indFinal><indPres>9</indPres>'
            '<indIntermed>0</indIntermed><procEmi>0</procEmi><verProc>FICTICIO-1.0</verProc></ide>'
            '<emit><CNPJ>99999999000191</CNPJ><xNome>EMITENTE FICTICIO LTDA</xNome><xFant>FICTICIO</xFant>'
            '<enderEmit><xLgr>RUA FICTICIA</xLgr><nro>100</nro><xBairro>CENTRO</xBairro>'
            '<cMun>3550308</cMun><xMun>Sao Paulo</xMun><UF>SP</UF><CEP>01000000</CEP><cPais>1058</cPais>'
            '<xPais>BRASIL</xPais></enderEmit><IE>111111111111</IE><CRT>3</CRT></emit>'
            '<dest><CNPJ>88888888000191</CNPJ><xNome>DESTINATARIO FICTICIO LTDA</xNome>'
            '<enderDest><xLgr>AVENIDA FICTICIA</xLgr><nro>200</nro><xBairro>BAIRRO</xBairro>'
            '<cMun>3304557</cMun><xMun>Rio de Janeiro</xMun><UF>RJ</UF><CEP>20000000</CEP><cPais>1058</cPais>'
            '<xPais>BRASIL</xPais></enderDest><indIEDest>1</indIEDest><IE>22222222</IE></dest>'
            '%s<total>%s</total><transp><modFrete>0</modFrete></transp>'
            '<pag><detPag><indPag>0</indPag><tPag>99</tPag><xPag>Outro</xPag><vPag>%s</vPag></detPag></pag>'
            '<infAdic><infCpl>DOCUMENTO FICTICIO PARA TESTES</infCpl></infAdic></infNFe></NFe>'
            '<protNFe versao="4.00"><infProt><tpAmb>2</tpAmb><verAplic>FICTICIO</verAplic><chNFe>%s</chNFe>'
            '<dhRecbto>%s</dhRecbto><nProt>135000000000001</nProt><cStat>100</cStat>'
            '<xMotivo>Autorizado o uso da NF-e</xMotivo></infProt></protNFe></nfeProc>\n'
            % (ch, nnf, dh_emi, dh_emi, ch[-1], ''.join(dets), total, v_pag, ch, dh_emi))


def ibscbs_tot(v_bc, v_uf, v_mun, v_cbs, mono=''):
    v_ibs = '%.2f' % (float(v_uf) + float(v_mun))
    return ('<vBCIBSCBS>%s</vBCIBSCBS><gIBS><gIBSUF><vDif>0.00</vDif><vDevTrib>0.00</vDevTrib>'
            '<vIBSUF>%s</vIBSUF></gIBSUF><gIBSMun><vDif>0.00</vDif><vDevTrib>0.00</vDevTrib>'
            '<vIBSMun>%s</vIBSMun></gIBSMun><vIBS>%s</vIBS><vCredPres>0.00</vCredPres>'
            '<vCredPresCondSus>0.00</vCredPresCondSus></gIBS><gCBS><vDif>0.00</vDif>'
            '<vDevTrib>0.00</vDevTrib><vCBS>%s</vCBS><vCredPres>0.00</vCredPres>'
            '<vCredPresCondSus>0.00</vCredPresCondSus></gCBS>%s'
            % (v_bc, v_uf, v_mun, v_ibs, v_cbs, mono))


def grava(nome, conteudo):
    with open(os.path.join(DIR, nome), 'w') as f:
        f.write(conteudo)


# 2026: vItem nao soma IBS/CBS (mesmos valores do XML de referencia de 2026).
DH_2026 = '2026-11-30T12:31:48-03:00'
ICMS_2026 = icms00('4342.80', '12.0000', '521.14')
ICMSTOT_2026 = {'vBC': '4342.80', 'vICMS': '521.14', 'vProd': '5398.80', 'vFrete': '265.68',
                'vDesc': '1321.68', 'vNF': '4342.80'}
grava('nfe_rtc_2026.xml', nfe(
    123, DH_2026,
    [det(1, '120.0000', '44.99', '5398.80',
         ICMS_2026 + ibscbs('3663.15', '0.1000', '3.66', '0.0000', '0.00', '0.9000', '32.97'),
         v_item='4342.80', v_frete='265.68', v_desc='1321.68')],
    ICMSTOT_2026, ibscbs_tot('3663.15', '3.66', '0.00', '32.97'), v_nf_tot='4342.80'))
grava('nfe_sem_rtc.xml', nfe(
    124, DH_2026,
    [det(1, '120.0000', '44.99', '5398.80', ICMS_2026, v_frete='265.68', v_desc='1321.68')],
    ICMSTOT_2026))

# 2027: vItem soma IBS e CBS; vNFTot = vNF + IBS + CBS.
DH_2027 = '2027-01-15T10:00:00-03:00'
ICMS_2027 = icms00('1030.00', '12.0000', '123.60')
ICMSTOT_2027 = {'vBC': '1030.00', 'vICMS': '123.60', 'vProd': '1000.00', 'vFrete': '50.00',
                'vDesc': '20.00', 'vNF': '1030.00'}


def det_2027(n):
    return det(n, '100.0000', '10.00', '1000.00',
               ICMS_2027 + ibscbs('1000.00', '0.1000', '1.00', '0.0000', '0.00', '0.9000', '9.00'),
               v_item='1040.00', v_frete='50.00', v_desc='20.00')


grava('nfe_rtc_2027.xml', nfe(
    125, DH_2027, [det_2027(1)], ICMSTOT_2027,
    ibscbs_tot('1000.00', '1.00', '0.00', '9.00'), v_nf_tot='1040.00'))

# 2027 com dois itens: o item 1 soma os tributos em vItem; o item 2 nao.
grava('nfe_rtc_2027_misto.xml', nfe(
    126, DH_2027,
    [det_2027(1),
     det(2, '10.0000', '5.00', '50.00',
         icms00('50.00', '12.0000', '6.00') + ibscbs('50.00', '0.1000', '0.05', '0.0000', '0.00', '0.9000', '0.45'),
         v_item='50.00')],
    {'vBC': '1080.00', 'vICMS': '129.60', 'vProd': '1050.00', 'vFrete': '50.00', 'vDesc': '20.00', 'vNF': '1080.00'},
    ibscbs_tot('1050.00', '1.05', '0.00', '9.45'), v_nf_tot='1090.00'))

# 2027 com 60 itens iguais, para ocupar mais de uma pagina.
grava('nfe_rtc_2027_paginas.xml', nfe(
    127, DH_2027, [det_2027(n) for n in range(1, 61)],
    {'vBC': '61800.00', 'vICMS': '7416.00', 'vProd': '60000.00', 'vFrete': '3000.00', 'vDesc': '1200.00',
     'vNF': '61800.00'},
    ibscbs_tot('60000.00', '60.00', '0.00', '540.00'), v_nf_tot='62400.00'))


def mono(grupos, v_tot_ibs, v_tot_cbs):
    return ('<IBSCBS><CST>620</CST><cClassTrib>620001</cClassTrib><gIBSCBSMono>%s'
            '<vTotIBSMonoItem>%s</vTotIBSMonoItem><vTotCBSMonoItem>%s</vTotCBSMonoItem></gIBSCBSMono></IBSCBS>'
            % (grupos, v_tot_ibs, v_tot_cbs))


# Monofasico: item 1 Ad Rem (padrao e retencao), item 2 Ad Valorem, item 3 so retido anteriormente.
MONO_AD_REM = mono(
    '<gIBSMonoAdRem><gMonoPadrao><qBCMono>1000.0000</qBCMono><adRemIBS>1.2345</adRemIBS>'
    '<vIBSMono>1234.50</vIBSMono></gMonoPadrao><gMonoReten><qBCMonoReten>500.0000</qBCMonoReten>'
    '<adRemIBSReten>0.5000</adRemIBSReten><vIBSMonoReten>250.00</vIBSMonoReten></gMonoReten></gIBSMonoAdRem>'
    '<gCBSMonoAdRem><gMonoPadrao><qBCMono>1000.0000</qBCMono><adRemCBS>0.9876</adRemCBS>'
    '<vCBSMono>987.60</vCBSMono></gMonoPadrao><gMonoReten><qBCMonoReten>500.0000</qBCMonoReten>'
    '<adRemCBSReten>0.4000</adRemCBSReten><vCBSMonoReten>200.00</vCBSMonoReten></gMonoReten></gCBSMonoAdRem>',
    '1484.50', '1187.60')
MONO_AD_VALOREM = mono(
    '<gIBSMonoAdValorem><gMonoPadrao><vBCMono>2000.00</vBCMono><pAliqMonoUF>0.1000</pAliqMonoUF>'
    '<vIBSMonoUF>2.00</vIBSMonoUF><pAliqMonoMun>0.0000</pAliqMonoMun><vIBSMonoMun>0.00</vIBSMonoMun>'
    '<vIBSMono>2.00</vIBSMono></gMonoPadrao></gIBSMonoAdValorem>'
    '<gCBSMonoAdValorem><gMonoPadrao><vBCMono>2000.00</vBCMono><pAliqMonoCBS>0.9000</pAliqMonoCBS>'
    '<vCBSMono>18.00</vCBSMono></gMonoPadrao></gCBSMonoAdValorem>',
    '2.00', '18.00')
MONO_RETIDO = mono(
    '<gIBSMonoAdRem><gMonoRet><vIBSMonoRet>10.00</vIBSMonoRet></gMonoRet></gIBSMonoAdRem>'
    '<gCBSMonoAdRem><gMonoRet><vCBSMonoRet>8.00</vCBSMonoRet></gMonoRet></gCBSMonoAdRem>',
    '10.00', '8.00')
ICMS_MONO = icms00('2000.00', '12.0000', '240.00')
grava('nfe_rtc_mono.xml', nfe(
    128, DH_2027,
    [det(1, '1000.0000', '2.00', '2000.00', ICMS_MONO + MONO_AD_REM, u_com='L'),
     det(2, '1000.0000', '2.00', '2000.00', ICMS_MONO + MONO_AD_VALOREM, u_com='L'),
     det(3, '1000.0000', '2.00', '2000.00', ICMS_MONO + MONO_RETIDO, u_com='L')],
    {'vBC': '6000.00', 'vICMS': '720.00', 'vProd': '6000.00', 'vNF': '6000.00'},
    ibscbs_tot('0.00', '0.00', '0.00', '0.00',
               '<gMono><vIBSMono>1236.50</vIBSMono><vCBSMono>1005.60</vCBSMono>'
               '<vIBSMonoReten>250.00</vIBSMonoReten><vCBSMonoReten>200.00</vCBSMonoReten>'
               '<vIBSMonoRet>10.00</vIBSMonoRet><vCBSMonoRet>8.00</vCBSMonoRet></gMono>')))


def imposto_seletivo(v_bc, p_is, v_is, ad_rem=None, u_trib=None, q_trib=None):
    especifica = ''
    if ad_rem is not None:
        especifica = '<adRemIS>%s</adRemIS><uTrib>%s</uTrib><qTrib>%s</qTrib>' % (ad_rem, u_trib, q_trib)
    return ('<IS><CSTIS>000</CSTIS><cClassTribIS>000001</cClassTribIS><vBCIS>%s</vBCIS><pIS>%s</pIS>%s'
            '<vIS>%s</vIS></IS>' % (v_bc, p_is, especifica, v_is))


# IS: item 1 Ad Valorem, item 2 so Ad Rem, item 3 misto.
IBSCBS_IS = ibscbs('1000.00', '0.1000', '1.00', '0.0000', '0.00', '0.9000', '9.00')
ICMS_IS = icms00('1000.00', '12.0000', '120.00')
grava('nfe_rtc_is.xml', nfe(
    129, DH_2027,
    [det(1, '1000.0000', '1.00', '1000.00', ICMS_IS + imposto_seletivo('1000.00', '10.0000', '100.00') + IBSCBS_IS,
         u_com='L'),
     det(2, '1000.0000', '1.00', '1000.00',
         ICMS_IS + imposto_seletivo('0.00', '0.0000', '2500.00', '2.5000', 'L', '1000.0000') + IBSCBS_IS, u_com='L'),
     det(3, '1000.0000', '1.00', '1000.00',
         ICMS_IS + imposto_seletivo('1000.00', '10.0000', '2600.00', '2.5000', 'L', '1000.0000') + IBSCBS_IS,
         u_com='L')],
    {'vBC': '3000.00', 'vICMS': '360.00', 'vProd': '3000.00', 'vNF': '3000.00'},
    ibscbs_tot('3000.00', '3.00', '0.00', '27.00'), is_tot='5200.00'))
