// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Icon registry for larpinq (ADR-077 semantic icon vocabulary).
//
// CnAppNav, CnIcon, CnIndexPage / CnDetailPage headers and empty states resolve
// an `icon` by PascalCase name through the registry that `registerIcons()`
// populates. A name that is not registered renders NO icon in the navigation —
// not a fallback glyph — so this file must cover every `icon` the manifests and
// register files name. Keep it in sync when you add a menu entry.
//
// Generated from the app's own manifests; every name is verified to exist in
// vue-material-design-icons.

import Account from 'vue-material-design-icons/Account.vue'
import AccountArrowLeftOutline from 'vue-material-design-icons/AccountArrowLeftOutline.vue'
import AccountBoxOutline from 'vue-material-design-icons/AccountBoxOutline.vue'
import AccountCheck from 'vue-material-design-icons/AccountCheck.vue'
import AccountGroup from 'vue-material-design-icons/AccountGroup.vue'
import AccountGroupOutline from 'vue-material-design-icons/AccountGroupOutline.vue'
import AccountHeartOutline from 'vue-material-design-icons/AccountHeartOutline.vue'
import AccountPlusOutline from 'vue-material-design-icons/AccountPlusOutline.vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import BankTransfer from 'vue-material-design-icons/BankTransfer.vue'
import BookOpenVariantOutline from 'vue-material-design-icons/BookOpenVariantOutline.vue'
import Briefcase from 'vue-material-design-icons/Briefcase.vue'
import BriefcaseAccountOutline from 'vue-material-design-icons/BriefcaseAccountOutline.vue'
import Calendar from 'vue-material-design-icons/Calendar.vue'
import CalendarCheck from 'vue-material-design-icons/CalendarCheck.vue'
import CalendarMonthOutline from 'vue-material-design-icons/CalendarMonthOutline.vue'
import CardAccountDetailsOutline from 'vue-material-design-icons/CardAccountDetailsOutline.vue'
import CartOutline from 'vue-material-design-icons/CartOutline.vue'
import CashCheck from 'vue-material-design-icons/CashCheck.vue'
import ChartBar from 'vue-material-design-icons/ChartBar.vue'
import ChartBoxOutline from 'vue-material-design-icons/ChartBoxOutline.vue'
import CheckAll from 'vue-material-design-icons/CheckAll.vue'
import ClipboardCheckOutline from 'vue-material-design-icons/ClipboardCheckOutline.vue'
import ClipboardList from 'vue-material-design-icons/ClipboardList.vue'
import CloseCircleOutline from 'vue-material-design-icons/CloseCircleOutline.vue'
import Cog from 'vue-material-design-icons/Cog.vue'
import CogOutline from 'vue-material-design-icons/CogOutline.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import DatabaseExport from 'vue-material-design-icons/DatabaseExport.vue'
import DatabaseImport from 'vue-material-design-icons/DatabaseImport.vue'
import DeleteClockOutline from 'vue-material-design-icons/DeleteClockOutline.vue'
import DramaMasks from 'vue-material-design-icons/DramaMasks.vue'
import Earth from 'vue-material-design-icons/Earth.vue'
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import EmailPlusOutline from 'vue-material-design-icons/EmailPlusOutline.vue'
import EmoticonSickOutline from 'vue-material-design-icons/EmoticonSickOutline.vue'
import FaceAgent from 'vue-material-design-icons/FaceAgent.vue'
import FileDocument from 'vue-material-design-icons/FileDocument.vue'
import FilePdfBox from 'vue-material-design-icons/FilePdfBox.vue'
import FileSign from 'vue-material-design-icons/FileSign.vue'
import FlashOutline from 'vue-material-design-icons/FlashOutline.vue'
import FolderOutline from 'vue-material-design-icons/FolderOutline.vue'
import FormatListBulletedType from 'vue-material-design-icons/FormatListBulletedType.vue'
import FormTextbox from 'vue-material-design-icons/FormTextbox.vue'
import Gauge from 'vue-material-design-icons/Gauge.vue'
import HelpCircleOutline from 'vue-material-design-icons/HelpCircleOutline.vue'
import History from 'vue-material-design-icons/History.vue'
import KeyVariant from 'vue-material-design-icons/KeyVariant.vue'
import Lightbulb from 'vue-material-design-icons/Lightbulb.vue'
import LinkVariant from 'vue-material-design-icons/LinkVariant.vue'
import MagicStaff from 'vue-material-design-icons/MagicStaff.vue'
import MapMarker from 'vue-material-design-icons/MapMarker.vue'
import MapMarkerOutline from 'vue-material-design-icons/MapMarkerOutline.vue'
import MapMarkerPath from 'vue-material-design-icons/MapMarkerPath.vue'
import MapOutline from 'vue-material-design-icons/MapOutline.vue'
import MedicalBag from 'vue-material-design-icons/MedicalBag.vue'
import MessageReplyTextOutline from 'vue-material-design-icons/MessageReplyTextOutline.vue'
import MinusCircleOutline from 'vue-material-design-icons/MinusCircleOutline.vue'
import Package from 'vue-material-design-icons/Package.vue'
import PencilOutline from 'vue-material-design-icons/PencilOutline.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import School from 'vue-material-design-icons/School.vue'
import ShieldAccountOutline from 'vue-material-design-icons/ShieldAccountOutline.vue'
import ShieldSwordOutline from 'vue-material-design-icons/ShieldSwordOutline.vue'
import SilverwareForkKnife from 'vue-material-design-icons/SilverwareForkKnife.vue'
import Sitemap from 'vue-material-design-icons/Sitemap.vue'
import SourceBranch from 'vue-material-design-icons/SourceBranch.vue'
import Star from 'vue-material-design-icons/Star.vue'
import StarOutline from 'vue-material-design-icons/StarOutline.vue'
import StarPlusOutline from 'vue-material-design-icons/StarPlusOutline.vue'
import StoreOutline from 'vue-material-design-icons/StoreOutline.vue'
import Sword from 'vue-material-design-icons/Sword.vue'
import SwordCross from 'vue-material-design-icons/SwordCross.vue'
import TicketOutline from 'vue-material-design-icons/TicketOutline.vue'
import TimelineClockOutline from 'vue-material-design-icons/TimelineClockOutline.vue'
import ToolboxOutline from 'vue-material-design-icons/ToolboxOutline.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import TrendingUp from 'vue-material-design-icons/TrendingUp.vue'
import Trophy from 'vue-material-design-icons/Trophy.vue'
import ViewDashboard from 'vue-material-design-icons/ViewDashboard.vue'
import ViewDashboardOutline from 'vue-material-design-icons/ViewDashboardOutline.vue'

export default {
	Account,
	AccountArrowLeftOutline,
	AccountBoxOutline,
	AccountCheck,
	AccountGroup,
	AccountGroupOutline,
	AccountHeartOutline,
	AccountPlusOutline,
	AlertCircleOutline,
	BankTransfer,
	BookOpenVariantOutline,
	Briefcase,
	BriefcaseAccountOutline,
	Calendar,
	CalendarCheck,
	CalendarMonthOutline,
	CardAccountDetailsOutline,
	CartOutline,
	CashCheck,
	ChartBar,
	ChartBoxOutline,
	CheckAll,
	ClipboardCheckOutline,
	ClipboardList,
	CloseCircleOutline,
	Cog,
	CogOutline,
	ContentCopy,
	DatabaseExport,
	DatabaseImport,
	DeleteClockOutline,
	DramaMasks,
	Earth,
	EmailOutline,
	EmailPlusOutline,
	EmoticonSickOutline,
	FaceAgent,
	FileDocument,
	FilePdfBox,
	FileSign,
	FlashOutline,
	FolderOutline,
	FormTextbox,
	FormatListBulletedType,
	Gauge,
	HelpCircleOutline,
	History,
	KeyVariant,
	Lightbulb,
	LinkVariant,
	MagicStaff,
	MapMarker,
	MapMarkerOutline,
	MapMarkerPath,
	MapOutline,
	MedicalBag,
	MessageReplyTextOutline,
	MinusCircleOutline,
	Package,
	PencilOutline,
	Plus,
	Refresh,
	School,
	ShieldAccountOutline,
	ShieldSwordOutline,
	SilverwareForkKnife,
	Sitemap,
	SourceBranch,
	Star,
	StarOutline,
	StarPlusOutline,
	StoreOutline,
	Sword,
	SwordCross,
	TicketOutline,
	TimelineClockOutline,
	ToolboxOutline,
	TrashCanOutline,
	TrendingUp,
	Trophy,
	ViewDashboard,
	ViewDashboardOutline,
}
