package com.example.ui.screens

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Mail
import androidx.compose.material.icons.filled.Menu
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Shield
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import kotlinx.coroutines.delay
import com.example.R
import com.example.data.db.NftLevelEntity
import com.example.data.model.CountryRegistry
import com.example.ui.theme.BorderDark
import com.example.ui.theme.CyanAccent
import com.example.ui.theme.EmeraldGreen
import com.example.ui.theme.GoldAccent
import com.example.ui.theme.SurfaceCard
import com.example.ui.theme.SurfaceCardElevated
import com.example.ui.theme.TextMuted
import com.example.ui.theme.TextPrimary
import com.example.ui.theme.TextSecondary
import java.util.Locale

private data class PreviewShareTier(
    val level: Int,
    val investmentPrice: Double,
    val dailyProfit: Double
)

private val DEFAULT_PREVIEW_TIERS = listOf(
    PreviewShareTier(1, 15.0, 3.0),
    PreviewShareTier(2, 30.0, 6.0),
    PreviewShareTier(3, 60.0, 12.0),
    PreviewShareTier(4, 120.0, 24.0),
    PreviewShareTier(5, 240.0, 48.0),
    PreviewShareTier(6, 480.0, 96.0),
    PreviewShareTier(7, 960.0, 192.0),
    PreviewShareTier(8, 1920.0, 384.0),
    PreviewShareTier(9, 3840.0, 768.0),
    PreviewShareTier(10, 7680.0, 1536.0),
    PreviewShareTier(11, 10000.0, 2000.0),
    PreviewShareTier(12, 50000.0, 10000.0)
)

@Composable
fun AuthScreen(
    initialTab: Int = 0, // 0 = Login, 1 = Register
    isLoading: Boolean = false,
    nftLevels: List<NftLevelEntity> = emptyList(),
    onLogin: (String, String) -> Unit,
    onRegister: (String, String, String, String, String, String, String, String, String?) -> Unit
) {
    var selectedTab by remember { mutableIntStateOf(initialTab) }
    var showAuthModal by remember { mutableStateOf(false) }

    // Login state starts empty (never expose admin or preset credentials)
    var loginEmail by remember { mutableStateOf("") }
    var loginPassword by remember { mutableStateOf("") }
    var showCustomerCareDialog by remember { mutableStateOf(false) }

    // Register state
    var regName by remember { mutableStateOf("") }
    var regEmail by remember { mutableStateOf("") }
    var regPassword by remember { mutableStateOf("") }
    var regConfirmPassword by remember { mutableStateOf("") }
    val selectedCountry = CountryRegistry.supportedCountries[0]
    val regDistrict = "California"
    val regCity = "San Francisco"
    val regAddress = ""
    var regReferralCode by remember { mutableStateOf("") }
    var quickCheckChallenge by remember { mutableStateOf(generateQuickCheckChallenge()) }
    var quickCheckSelected by remember { mutableStateOf<List<Int>>(emptyList()) }
    var quickCheckVerified by remember { mutableStateOf(false) }
    var quickCheckError by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(quickCheckError) {
        if (quickCheckError != null) {
            delay(550)
            quickCheckChallenge = generateQuickCheckChallenge()
            quickCheckSelected = emptyList()
            quickCheckVerified = false
            quickCheckError = null
        }
    }

    val previewTiers = remember(nftLevels) {
        if (nftLevels.isNotEmpty()) {
            nftLevels.sortedBy { it.level }.map {
                PreviewShareTier(
                    level = it.level,
                    investmentPrice = it.investmentPrice,
                    dailyProfit = it.investmentPrice * it.targetReturnRate
                )
            }
        } else {
            DEFAULT_PREVIEW_TIERS
        }
    }

    val lightInk = Color(0xFF0F172A)
    val lightSubInk = Color(0xFF475569)
    val heroCardBg = Color(0xFFF5F6F8)
    val skyMenuBlue = Color(0xFF38BDF8)

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(Color.White)
    ) {
        // TOP WHITE HEADER BAR (V-MAX LEFT, JOIN + SKY MENU RIGHT)
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .background(Color.White)
                .padding(horizontal = 16.dp, vertical = 12.dp),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                Image(
                    painter = painterResource(id = R.drawable.vmax_launcher_icon),
                    contentDescription = "V-MAX Logo",
                    contentScale = ContentScale.Crop,
                    modifier = Modifier
                        .size(32.dp)
                        .clip(RoundedCornerShape(8.dp))
                )
                Text(
                    text = "V-MAX",
                    fontSize = 22.sp,
                    fontWeight = FontWeight.Black,
                    color = lightInk,
                    letterSpacing = (-0.5).sp
                )
            }

            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                Button(
                    onClick = {
                        selectedTab = 1
                        showAuthModal = true
                    },
                    colors = ButtonDefaults.buttonColors(
                        containerColor = Color(0xFF111827),
                        contentColor = Color.White
                    ),
                    shape = RoundedCornerShape(999.dp),
                    contentPadding = PaddingValues(horizontal = 16.dp, vertical = 8.dp),
                    modifier = Modifier.height(40.dp)
                ) {
                    Text("Join V-MAX", fontSize = 13.sp, fontWeight = FontWeight.Bold)
                }

                Box(
                    modifier = Modifier
                        .size(40.dp)
                        .clip(RoundedCornerShape(10.dp))
                        .background(skyMenuBlue)
                        .clickable {
                            selectedTab = 0
                            showAuthModal = true
                        },
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        imageVector = Icons.Default.Menu,
                        contentDescription = "Open Menu",
                        tint = lightInk,
                        modifier = Modifier.size(22.dp)
                    )
                }
            }
        }

        // SCROLLABLE WHITE LANDING BODY
        Column(
            modifier = Modifier
                .fillMaxSize()
                .verticalScroll(rememberScrollState())
                .padding(horizontal = 14.dp, vertical = 6.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp)
        ) {
            // 1. ONEPAY-INSPIRED CLEAN HERO CARD
            Card(
                shape = RoundedCornerShape(26.dp),
                colors = CardDefaults.cardColors(containerColor = heroCardBg),
                border = BorderStroke(1.dp, Color(0xFFE5E7EB)),
                modifier = Modifier.fillMaxWidth()
            ) {
                Column(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 18.dp, vertical = 26.dp),
                    horizontalAlignment = Alignment.CenterHorizontally
                ) {
                    Text(
                        text = buildAnnotatedString {
                            withStyle(SpanStyle(fontWeight = FontWeight.ExtraBold, color = lightInk)) {
                                append("V-MAX ")
                            }
                            withStyle(SpanStyle(fontWeight = FontWeight.Normal, color = lightSubInk)) {
                                append("Profit")
                            }
                        },
                        fontSize = 18.sp
                    )

                    Spacer(modifier = Modifier.height(10.dp))

                    Text(
                        text = "Earn $3 to $1,000\nDaily Income\nOpportunity",
                        fontSize = 31.sp,
                        fontWeight = FontWeight.Black,
                        lineHeight = 35.sp,
                        letterSpacing = (-0.8).sp,
                        color = lightInk,
                        textAlign = TextAlign.Center
                    )

                    Spacer(modifier = Modifier.height(10.dp))

                    Text(
                        text = "Start earning with as little as $15.*",
                        fontSize = 16.sp,
                        fontWeight = FontWeight.Medium,
                        color = lightSubInk,
                        textAlign = TextAlign.Center
                    )

                    Spacer(modifier = Modifier.height(20.dp))

                    // Two prominent "Get started"-style pills: Register & Login
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(10.dp, Alignment.CenterHorizontally)
                    ) {
                        Button(
                            onClick = {
                                selectedTab = 1
                                showAuthModal = true
                            },
                            colors = ButtonDefaults.buttonColors(
                                containerColor = Color(0xFF111827),
                                contentColor = Color.White
                            ),
                            shape = RoundedCornerShape(999.dp),
                            modifier = Modifier
                                .weight(1f)
                                .height(52.dp)
                        ) {
                            Text("Register", fontSize = 16.sp, fontWeight = FontWeight.Bold)
                        }

                        OutlinedButton(
                            onClick = {
                                selectedTab = 0
                                showAuthModal = true
                            },
                            colors = ButtonDefaults.outlinedButtonColors(
                                containerColor = Color.White,
                                contentColor = Color(0xFF111827)
                            ),
                            border = BorderStroke(1.5.dp, Color(0xFFCBD5E1)),
                            shape = RoundedCornerShape(999.dp),
                            modifier = Modifier
                                .weight(1f)
                                .height(52.dp)
                        ) {
                            Text("Login", fontSize = 16.sp, fontWeight = FontWeight.Bold)
                        }
                    }

                    Spacer(modifier = Modifier.height(18.dp))

                    Image(
                        painter = painterResource(id = R.drawable.img_vmax_hero_3d),
                        contentDescription = "V-MAX Mobile Profit and Coins",
                        contentScale = ContentScale.Fit,
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(235.dp)
                            .clip(RoundedCornerShape(18.dp))
                    )
                }
            }

            // 2. LARGE FEATURE BOXES (24 HOUR SUPPORT & INSTANT DEPOSIT/WITHDRAW)
            Card(
                shape = RoundedCornerShape(20.dp),
                colors = CardDefaults.cardColors(containerColor = Color.White),
                border = BorderStroke(1.5.dp, Color(0xFFE2E8F0)),
                modifier = Modifier.fillMaxWidth()
            ) {
                Column(modifier = Modifier.padding(18.dp)) {
                    Box(
                        modifier = Modifier
                            .clip(RoundedCornerShape(999.dp))
                            .background(Color(0xFFE0F2FE))
                            .padding(horizontal = 10.dp, vertical = 4.dp)
                    ) {
                        Text("ALWAYS ONLINE", fontSize = 10.sp, fontWeight = FontWeight.Bold, color = Color(0xFF0369A1))
                    }
                    Spacer(modifier = Modifier.height(8.dp))
                    Text("24 Hour Support", fontSize = 20.sp, fontWeight = FontWeight.Black, color = lightInk)
                    Spacer(modifier = Modifier.height(4.dp))
                    Text(
                        "Get dedicated 24-hour live customer care anytime you need help with your account.",
                        fontSize = 13.sp,
                        color = lightSubInk,
                        lineHeight = 18.sp
                    )
                }
            }

            Card(
                shape = RoundedCornerShape(20.dp),
                colors = CardDefaults.cardColors(containerColor = Color.White),
                border = BorderStroke(1.5.dp, Color(0xFFE2E8F0)),
                modifier = Modifier.fillMaxWidth()
            ) {
                Column(modifier = Modifier.padding(18.dp)) {
                    Box(
                        modifier = Modifier
                            .clip(RoundedCornerShape(999.dp))
                            .background(Color(0xFFDCFCE7))
                            .padding(horizontal = 10.dp, vertical = 4.dp)
                    ) {
                        Text("BEP20 AUTOMATED", fontSize = 10.sp, fontWeight = FontWeight.Bold, color = Color(0xFF15803D))
                    }
                    Spacer(modifier = Modifier.height(8.dp))
                    Text("Instant Deposit & Withdraw", fontSize = 20.sp, fontWeight = FontWeight.Black, color = lightInk)
                    Spacer(modifier = Modifier.height(4.dp))
                    Text(
                        "Fast on-chain BSC BEP20 USDT verification and smooth withdrawals directly to your wallet.",
                        fontSize = 13.sp,
                        color = lightSubInk,
                        lineHeight = 18.sp
                    )
                }
            }

            // 3. SHORT SHARE LEVELS & DAILY INCOME PREVIEW
            Card(
                shape = RoundedCornerShape(20.dp),
                colors = CardDefaults.cardColors(containerColor = Color(0xFFF8FAFC)),
                border = BorderStroke(1.dp, Color(0xFFE2E8F0)),
                modifier = Modifier.fillMaxWidth()
            ) {
                Column(modifier = Modifier.padding(16.dp)) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Column {
                            Text("Share Levels & Daily Income", fontSize = 16.sp, fontWeight = FontWeight.Bold, color = lightInk)
                            Text("Start from $15 • 180-Day Cycle", fontSize = 11.sp, color = lightSubInk)
                        }
                        Button(
                            onClick = {
                                selectedTab = 1
                                showAuthModal = true
                            },
                            colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF111827), contentColor = Color.White),
                            shape = RoundedCornerShape(999.dp),
                            contentPadding = PaddingValues(horizontal = 14.dp, vertical = 6.dp),
                            modifier = Modifier.height(36.dp)
                        ) {
                            Text("Join Now", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                        }
                    }

                    Spacer(modifier = Modifier.height(12.dp))

                    previewTiers.chunked(3).forEach { rowTiers ->
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(bottom = 8.dp),
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            rowTiers.forEach { tier ->
                                Column(
                                    modifier = Modifier
                                        .weight(1f)
                                        .clip(RoundedCornerShape(12.dp))
                                        .background(Color.White)
                                        .border(1.dp, Color(0xFFE2E8F0), RoundedCornerShape(12.dp))
                                        .padding(10.dp)
                                ) {
                                    Text("Level ${tier.level}", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = lightSubInk)
                                    Text("$${formatCompactNumber(tier.investmentPrice)}", fontSize = 15.sp, fontWeight = FontWeight.Black, color = lightInk)
                                    Text("+$${formatCompactNumber(tier.dailyProfit)}/d", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = Color(0xFF15803D))
                                }
                            }
                            repeat(3 - rowTiers.size) {
                                Spacer(modifier = Modifier.weight(1f))
                            }
                        }
                    }
                }
            }

            Spacer(modifier = Modifier.height(18.dp))
        }
    }

    // AUTH MODAL DIALOG (OPENED WHEN USER TAPS REGISTER, LOGIN, OR JOIN V-MAX)
    if (showAuthModal) {
        Dialog(
            onDismissRequest = { if (!isLoading) showAuthModal = false },
            properties = DialogProperties(usePlatformDefaultWidth = false)
        ) {
            Card(
                shape = RoundedCornerShape(22.dp),
                colors = CardDefaults.cardColors(containerColor = SurfaceCard),
                border = BorderStroke(1.dp, CyanAccent.copy(alpha = 0.3f)),
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp)
            ) {
                Column(
                    modifier = Modifier
                        .verticalScroll(rememberScrollState())
                        .padding(18.dp)
                ) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Row(
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Image(
                                painter = painterResource(id = R.drawable.vmax_launcher_icon),
                                contentDescription = "V-MAX",
                                contentScale = ContentScale.Crop,
                                modifier = Modifier
                                    .size(34.dp)
                                    .clip(RoundedCornerShape(10.dp))
                            )
                            Text("V-MAX Account", fontSize = 18.sp, fontWeight = FontWeight.Bold, color = TextPrimary)
                        }
                        IconButton(onClick = { if (!isLoading) showAuthModal = false }) {
                            Icon(Icons.Default.Close, contentDescription = "Close", tint = TextSecondary)
                        }
                    }

                    Spacer(modifier = Modifier.height(10.dp))

                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        Button(
                            onClick = { selectedTab = 0 },
                            colors = ButtonDefaults.buttonColors(
                                containerColor = if (selectedTab == 0) CyanAccent else SurfaceCardElevated,
                                contentColor = if (selectedTab == 0) Color.Black else TextSecondary
                            ),
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier
                                .weight(1f)
                                .height(48.dp)
                        ) {
                            Text("Login", fontWeight = FontWeight.Bold, fontSize = 15.sp)
                        }

                        Button(
                            onClick = { selectedTab = 1 },
                            colors = ButtonDefaults.buttonColors(
                                containerColor = if (selectedTab == 1) CyanAccent else SurfaceCardElevated,
                                contentColor = if (selectedTab == 1) Color.Black else TextSecondary
                            ),
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier
                                .weight(1f)
                                .height(48.dp)
                        ) {
                            Text("Register", fontWeight = FontWeight.Bold, fontSize = 15.sp)
                        }
                    }

                    Spacer(modifier = Modifier.height(14.dp))

                    if (selectedTab == 0) {
                        Text(text = "Email Address", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = TextPrimary)
                        Spacer(modifier = Modifier.height(6.dp))
                        OutlinedTextField(
                            value = loginEmail,
                            onValueChange = { loginEmail = it },
                            placeholder = { Text("Enter your email", color = TextMuted) },
                            singleLine = true,
                            leadingIcon = { Icon(Icons.Default.Mail, contentDescription = null, tint = TextMuted) },
                            colors = OutlinedTextFieldDefaults.colors(
                                focusedBorderColor = CyanAccent,
                                unfocusedBorderColor = BorderDark,
                                focusedTextColor = TextPrimary,
                                unfocusedTextColor = TextPrimary
                            ),
                            modifier = Modifier
                                .fillMaxWidth()
                                .testTag("login_email_input")
                        )

                        Spacer(modifier = Modifier.height(12.dp))

                        Text(text = "Password", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = TextPrimary)
                        Spacer(modifier = Modifier.height(6.dp))
                        OutlinedTextField(
                            value = loginPassword,
                            onValueChange = { loginPassword = it },
                            placeholder = { Text("Enter your password", color = TextMuted) },
                            singleLine = true,
                            visualTransformation = PasswordVisualTransformation(),
                            leadingIcon = { Icon(Icons.Default.Lock, contentDescription = null, tint = TextMuted) },
                            colors = OutlinedTextFieldDefaults.colors(
                                focusedBorderColor = CyanAccent,
                                unfocusedBorderColor = BorderDark,
                                focusedTextColor = TextPrimary,
                                unfocusedTextColor = TextPrimary
                            ),
                            modifier = Modifier
                                .fillMaxWidth()
                                .testTag("login_password_input")
                        )

                        Spacer(modifier = Modifier.height(18.dp))

                        Button(
                            onClick = { onLogin(loginEmail, loginPassword) },
                            colors = ButtonDefaults.buttonColors(containerColor = CyanAccent, contentColor = Color.Black),
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier
                                .fillMaxWidth()
                                .height(52.dp)
                                .testTag("submit_login_button")
                        ) {
                            Text("Login to Account", fontWeight = FontWeight.Black, fontSize = 15.sp)
                        }

                        Spacer(modifier = Modifier.height(10.dp))

                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .clickable { showCustomerCareDialog = true }
                                .padding(vertical = 4.dp),
                            horizontalArrangement = Arrangement.Center
                        ) {
                            Text(
                                text = "Forgot Password? Contact 24/7 Customer Care",
                                fontSize = 11.sp,
                                fontWeight = FontWeight.SemiBold,
                                color = GoldAccent
                            )
                        }
                    } else {
                        Text(text = "Full Name *", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = TextPrimary)
                        Spacer(modifier = Modifier.height(4.dp))
                        OutlinedTextField(
                            value = regName,
                            onValueChange = { regName = it },
                            placeholder = { Text("e.g. Partho Roy", color = TextMuted) },
                            singleLine = true,
                            leadingIcon = { Icon(Icons.Default.Person, contentDescription = null, tint = TextMuted) },
                            colors = OutlinedTextFieldDefaults.colors(
                                focusedBorderColor = CyanAccent,
                                unfocusedBorderColor = BorderDark,
                                focusedTextColor = TextPrimary,
                                unfocusedTextColor = TextPrimary
                            ),
                            modifier = Modifier
                                .fillMaxWidth()
                                .testTag("register_name_input")
                        )

                        Spacer(modifier = Modifier.height(10.dp))

                        Text(text = "Email Address (Gmail) *", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = TextPrimary)
                        Spacer(modifier = Modifier.height(4.dp))
                        OutlinedTextField(
                            value = regEmail,
                            onValueChange = { regEmail = it },
                            placeholder = { Text("e.g. yourname@gmail.com", color = TextMuted) },
                            singleLine = true,
                            leadingIcon = { Icon(Icons.Default.Mail, contentDescription = null, tint = TextMuted) },
                            colors = OutlinedTextFieldDefaults.colors(
                                focusedBorderColor = CyanAccent,
                                unfocusedBorderColor = BorderDark,
                                focusedTextColor = TextPrimary,
                                unfocusedTextColor = TextPrimary
                            ),
                            modifier = Modifier
                                .fillMaxWidth()
                                .testTag("register_email_input")
                        )

                        Spacer(modifier = Modifier.height(10.dp))

                        Text(text = "Password *", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = TextPrimary)
                        Spacer(modifier = Modifier.height(4.dp))
                        OutlinedTextField(
                            value = regPassword,
                            onValueChange = { regPassword = it },
                            placeholder = { Text("At least 6 characters", color = TextMuted) },
                            singleLine = true,
                            visualTransformation = PasswordVisualTransformation(),
                            leadingIcon = { Icon(Icons.Default.Lock, contentDescription = null, tint = TextMuted) },
                            colors = OutlinedTextFieldDefaults.colors(
                                focusedBorderColor = CyanAccent,
                                unfocusedBorderColor = BorderDark,
                                focusedTextColor = TextPrimary,
                                unfocusedTextColor = TextPrimary
                            ),
                            modifier = Modifier
                                .fillMaxWidth()
                                .testTag("register_password_input")
                        )

                        Spacer(modifier = Modifier.height(10.dp))

                        Text(text = "Confirm Password *", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = TextPrimary)
                        Spacer(modifier = Modifier.height(4.dp))
                        OutlinedTextField(
                            value = regConfirmPassword,
                            onValueChange = { regConfirmPassword = it },
                            placeholder = { Text("Re-enter password", color = TextMuted) },
                            singleLine = true,
                            visualTransformation = PasswordVisualTransformation(),
                            leadingIcon = { Icon(Icons.Default.Lock, contentDescription = null, tint = TextMuted) },
                            colors = OutlinedTextFieldDefaults.colors(
                                focusedBorderColor = CyanAccent,
                                unfocusedBorderColor = BorderDark,
                                focusedTextColor = TextPrimary,
                                unfocusedTextColor = TextPrimary
                            ),
                            modifier = Modifier
                                .fillMaxWidth()
                                .testTag("register_confirm_password_input")
                        )

                        Spacer(modifier = Modifier.height(10.dp))

                        Text(text = "Referral Code (Optional)", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = TextPrimary)
                        Spacer(modifier = Modifier.height(4.dp))
                        OutlinedTextField(
                            value = regReferralCode,
                            onValueChange = { regReferralCode = it },
                            placeholder = { Text("e.g. VMAX-772910 or leave blank", color = TextMuted) },
                            singleLine = true,
                            colors = OutlinedTextFieldDefaults.colors(
                                focusedBorderColor = CyanAccent,
                                unfocusedBorderColor = BorderDark,
                                focusedTextColor = TextPrimary,
                                unfocusedTextColor = TextPrimary
                            ),
                            modifier = Modifier.fillMaxWidth()
                        )

                        Spacer(modifier = Modifier.height(12.dp))

                        QuickCheckCaptchaBox(
                            challenge = quickCheckChallenge,
                            selectedValues = quickCheckSelected,
                            isVerified = quickCheckVerified,
                            errorMessage = quickCheckError,
                            onRefresh = {
                                quickCheckChallenge = generateQuickCheckChallenge()
                                quickCheckSelected = emptyList()
                                quickCheckVerified = false
                                quickCheckError = null
                            },
                            onBubbleTap = { tappedVal ->
                                if (!quickCheckVerified && !quickCheckSelected.contains(tappedVal)) {
                                    val expectedNext = quickCheckChallenge.expectedOrder.getOrNull(quickCheckSelected.size)
                                    if (tappedVal != expectedNext) {
                                        quickCheckError = "Wrong order! Tap smallest to largest"
                                    } else {
                                        val nextSelected = quickCheckSelected + tappedVal
                                        quickCheckSelected = nextSelected
                                        quickCheckError = null
                                        if (nextSelected.size == 3) {
                                            quickCheckVerified = true
                                        }
                                    }
                                }
                            }
                        )

                        Spacer(modifier = Modifier.height(16.dp))

                        Button(
                            onClick = {
                                if (!quickCheckVerified || quickCheckSelected.size != 3) {
                                    quickCheckError = "Tap smallest to largest first"
                                } else {
                                    onRegister(
                                        regName,
                                        regEmail,
                                        regPassword,
                                        regConfirmPassword,
                                        selectedCountry.name,
                                        regDistrict,
                                        regCity,
                                        regAddress,
                                        regReferralCode.ifBlank { null }
                                    )
                                }
                            },
                            enabled = !isLoading,
                            colors = ButtonDefaults.buttonColors(
                                containerColor = Color(0xFF0B63E5),
                                contentColor = Color.White
                            ),
                            shape = RoundedCornerShape(999.dp),
                            modifier = Modifier
                                .fillMaxWidth()
                                .height(52.dp)
                                .testTag("submit_register_button")
                        ) {
                            if (isLoading) {
                                CircularProgressIndicator(
                                    modifier = Modifier.size(18.dp),
                                    color = Color.White,
                                    strokeWidth = 2.dp
                                )
                                Spacer(modifier = Modifier.width(8.dp))
                                Text("Creating account...", fontWeight = FontWeight.Bold, fontSize = 15.sp)
                            } else {
                                Text("Create account", fontWeight = FontWeight.Bold, fontSize = 16.sp)
                            }
                        }

                        Spacer(modifier = Modifier.height(14.dp))

                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .clickable { selectedTab = 0 }
                                .padding(vertical = 4.dp),
                            horizontalArrangement = Arrangement.Center
                        ) {
                            Text(
                                text = "Already have an account? ",
                                fontSize = 13.sp,
                                color = TextSecondary
                            )
                            Text(
                                text = "Sign in",
                                fontSize = 13.sp,
                                fontWeight = FontWeight.Bold,
                                color = Color(0xFF38BDF8)
                            )
                        }

                        Spacer(modifier = Modifier.height(10.dp))
                        HorizontalDivider(color = BorderDark)
                        Spacer(modifier = Modifier.height(10.dp))

                        Text(
                            text = "© 2026 V-MAX Profit • vmaxprofit.com\nAll rights reserved.",
                            fontSize = 11.sp,
                            color = TextMuted,
                            textAlign = TextAlign.Center,
                            lineHeight = 16.sp,
                            modifier = Modifier.fillMaxWidth()
                        )
                    }
                }
            }
        }
    }

    if (showCustomerCareDialog) {
        AlertDialog(
            onDismissRequest = { showCustomerCareDialog = false },
            title = {
                Text("Customer Care Security Desk", fontWeight = FontWeight.Bold, color = TextPrimary)
            },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(
                        "For account security on V-MAX Profit, password resets are handled directly through Verified 24/7 Customer Care.",
                        fontSize = 12.sp,
                        color = TextSecondary
                    )
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(8.dp))
                            .background(SurfaceCardElevated)
                            .padding(10.dp)
                    ) {
                        Column {
                            Text("Official Security Email:", fontSize = 10.sp, color = TextMuted)
                            Text("support@vmaxprofitshare.com", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = CyanAccent)
                            Spacer(modifier = Modifier.height(4.dp))
                            Text("Telegram Hotline:", fontSize = 10.sp, color = TextMuted)
                            Text("@VMax_CustomerCare_Official", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = EmeraldGreen)
                        }
                    }
                }
            },
            confirmButton = {
                Button(
                    onClick = { showCustomerCareDialog = false },
                    colors = ButtonDefaults.buttonColors(containerColor = CyanAccent, contentColor = Color.Black)
                ) {
                    Text("Close", fontWeight = FontWeight.Bold)
                }
            },
            containerColor = SurfaceCard
        )
    }
}

private fun formatCompactNumber(value: Double): String {
    return if (value % 1.0 == 0.0) {
        String.format(Locale.US, "%,d", value.toLong())
    } else {
        String.format(Locale.US, "%,.2f", value)
    }
}

private data class QuickCheckBubble(
    val value: Int,
    val xFraction: Float,
    val yFraction: Float,
    val rotation: Float
)

private data class QuickCheckSlot(
    val xFraction: Float,
    val yFraction: Float,
    val rotation: Float
)

private data class QuickCheckChallenge(
    val bubbles: List<QuickCheckBubble>,
    val decoys: List<QuickCheckSlot>,
    val expectedOrder: List<Int>
)

private fun generateQuickCheckChallenge(): QuickCheckChallenge {
    val nums = (1..9).shuffled().take(3)
    val slots = listOf(
        QuickCheckSlot(0.10f, 0.16f, -6f),
        QuickCheckSlot(0.40f, 0.10f, 6f),
        QuickCheckSlot(0.70f, 0.22f, -5f),
        QuickCheckSlot(0.22f, 0.54f, 5f),
        QuickCheckSlot(0.56f, 0.58f, -6f)
    ).shuffled()

    val bubbles = nums.mapIndexed { idx, value ->
        QuickCheckBubble(
            value = value,
            xFraction = slots[idx].xFraction,
            yFraction = slots[idx].yFraction,
            rotation = slots[idx].rotation
        )
    }
    return QuickCheckChallenge(
        bubbles = bubbles,
        decoys = listOf(slots[3], slots[4]),
        expectedOrder = nums.sorted()
    )
}

@Composable
private fun QuickCheckCaptchaBox(
    challenge: QuickCheckChallenge,
    selectedValues: List<Int>,
    isVerified: Boolean,
    errorMessage: String?,
    onRefresh: () -> Unit,
    onBubbleTap: (Int) -> Unit
) {
    val borderColor = when {
        errorMessage != null -> Color(0xFFDC2626)
        isVerified -> Color(0xFF10B981)
        else -> Color(0xFFE2E8F0)
    }

    Card(
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        border = BorderStroke(1.5.dp, borderColor),
        modifier = Modifier.fillMaxWidth()
    ) {
        Column {
            // Header row: Shield + Quick check + Refresh
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .background(Color(0xFFF8FAFC))
                    .padding(horizontal = 14.dp, vertical = 10.dp),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Icon(
                        imageVector = Icons.Default.Shield,
                        contentDescription = null,
                        tint = Color(0xFF475569),
                        modifier = Modifier.size(18.dp)
                    )
                    Text(
                        text = "Quick check",
                        fontSize = 14.sp,
                        fontWeight = FontWeight.Bold,
                        color = Color(0xFF0F172A)
                    )
                }

                IconButton(
                    onClick = onRefresh,
                    modifier = Modifier.size(32.dp)
                ) {
                    Icon(
                        imageVector = Icons.Default.Refresh,
                        contentDescription = "Refresh Quick check",
                        tint = Color(0xFF64748B),
                        modifier = Modifier.size(18.dp)
                    )
                }
            }

            HorizontalDivider(color = Color(0xFFE2E8F0))

            Column(modifier = Modifier.padding(12.dp)) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    val statusText = when {
                        errorMessage != null -> errorMessage
                        isVerified -> "Verified ✓"
                        selectedValues.isNotEmpty() -> "Selected ${selectedValues.size}/3 • Ascending"
                        else -> "Tap smallest to largest"
                    }
                    val statusColor = when {
                        errorMessage != null -> Color(0xFFDC2626)
                        isVerified -> Color(0xFF059669)
                        else -> Color(0xFF64748B)
                    }
                    Text(
                        text = statusText,
                        fontSize = 12.sp,
                        fontWeight = FontWeight.Bold,
                        color = statusColor
                    )

                    Row(horizontalArrangement = Arrangement.spacedBy(5.dp)) {
                        for (i in 1..3) {
                            Box(
                                modifier = Modifier
                                    .width(20.dp)
                                    .height(5.dp)
                                    .clip(RoundedCornerShape(999.dp))
                                    .background(
                                        if (selectedValues.size >= i) Color(0xFF10B981) else Color(0xFFE2E8F0)
                                    )
                            )
                        }
                    }
                }

                Spacer(modifier = Modifier.height(10.dp))

                BoxWithConstraints(
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(128.dp)
                        .clip(RoundedCornerShape(12.dp))
                        .background(Color(0xFFF3F6FA))
                        .border(1.dp, Color(0xFFE2E8F0), RoundedCornerShape(12.dp))
                ) {
                    val boxW = maxWidth
                    val boxH = maxHeight

                    // Wavy security strokes
                    Canvas(modifier = Modifier.fillMaxSize()) {
                        val w = size.width
                        val h = size.height
                        val p1 = Path().apply {
                            moveTo(-10f, h * 0.25f)
                            quadraticTo(w * 0.30f, h * 0.78f, w * 0.60f, h * 0.38f)
                            quadraticTo(w * 0.85f, h * 0.12f, w + 10f, h * 0.64f)
                        }
                        val p2 = Path().apply {
                            moveTo(-10f, h * 0.68f)
                            quadraticTo(w * 0.28f, h * 0.15f, w * 0.56f, h * 0.58f)
                            quadraticTo(w * 0.82f, h * 0.88f, w + 10f, h * 0.30f)
                        }
                        drawPath(p1, Color(0xFFCBD5E1), style = Stroke(width = 2.5f))
                        drawPath(p2, Color(0xFFD1D5DB), style = Stroke(width = 2f))
                    }

                    // Blank decoy bubbles
                    challenge.decoys.forEach { d ->
                        Box(
                            modifier = Modifier
                                .offset(x = boxW * d.xFraction, y = boxH * d.yFraction)
                                .rotate(d.rotation)
                                .width(52.dp)
                                .height(34.dp)
                                .clip(RoundedCornerShape(9.dp))
                                .background(Color(0xFFDDE3EB))
                        )
                    }

                    // Numbered speech bubbles
                    challenge.bubbles.forEach { b ->
                        val isSel = selectedValues.contains(b.value)
                        Box(
                            modifier = Modifier
                                .offset(x = boxW * b.xFraction, y = boxH * b.yFraction)
                                .rotate(b.rotation)
                                .width(54.dp)
                                .height(36.dp)
                                .clip(RoundedCornerShape(9.dp))
                                .background(if (isSel) Color(0xFF10B981) else Color.White)
                                .border(
                                    width = 1.5.dp,
                                    color = if (isSel) Color(0xFF059669) else Color(0xFF94A3B8),
                                    shape = RoundedCornerShape(9.dp)
                                )
                                .clickable { onBubbleTap(b.value) }
                                .testTag("captcha_bubble_${b.value}"),
                            contentAlignment = Alignment.Center
                        ) {
                            Text(
                                text = b.value.toString(),
                                fontSize = 15.sp,
                                fontWeight = FontWeight.Black,
                                color = if (isSel) Color.White else Color(0xFF0F172A)
                            )
                        }
                    }
                }
            }
        }
    }
}
